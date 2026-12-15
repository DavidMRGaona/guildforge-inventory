<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Barcode;

use Carbon\CarbonImmutable;
use finfo;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Application\DTOs\Barcode\BookCoverDTO;
use Modules\Inventory\Application\DTOs\Barcode\BookDTO;
use Modules\Inventory\Application\Services\BookCatalogueInterface;
use Modules\Inventory\Domain\Exceptions\BookCatalogueUnavailableException;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Throwable;

/**
 * Open Library, without a key: the book's data from openlibrary.org, its cover from
 * covers.openlibrary.org, which hands it to the Internet Archive (archive.org, then one of its
 * ia<n>.us.archive.org servers). Only the ISBN is sent, over https, without cookies, a few
 * seconds at most per request and only to those hosts: every redirect is checked before it is
 * followed. What comes back is read up to a limit and never logged; a log names the host, the
 * status and the class of an exception, nothing else.
 */
final readonly class OpenLibraryBookCatalogue implements BookCatalogueInterface
{
    public const int TIMEOUT_SECONDS = 3;

    /** The book's data: far more than any entry takes */
    public const int MAX_DATA_BYTES = 512 * 1024;

    public const int MAX_COVER_BYTES = 2 * 1024 * 1024;

    /** Redirects a cover may take: the covers host, then the archive, then its server */
    public const int MAX_REDIRECTS = 3;

    private const string DATA_HOST = 'openlibrary.org';

    /** Where a cover is first asked for: one of COVER_HOSTS */
    private const string COVER_URL = 'https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false';

    /**
     * Every host a cover is fetched from, each matched whole: the covers host, the archive it
     * redirects to and the archive's own servers (ia, digits, us.archive.org)
     */
    private const array COVER_HOSTS = [
        '/^covers\.openlibrary\.org$/D',
        '/^archive\.org$/D',
        '/^ia\d+\.us\.archive\.org$/D',
    ];

    private const int MAX_AUTHORS = 5;

    private const int MAX_PUBLISHERS = 3;

    /** Longest name of an author or a publisher kept */
    private const int MAX_NAME_LENGTH = 200;

    private const array REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    public function find(Barcode $isbn): ?BookDTO
    {
        // Digits only: nothing to encode
        $url = sprintf('https://%s/api/books?bibkeys=ISBN:%s&format=json&jscmd=data', self::DATA_HOST, $isbn->value);
        $status = null;

        try {
            $deadline = $this->deadline();
            $response = $this->request($url, 'application/json');
            $status = $response->status();
            $body = $response->successful() && $status === 200 ? $this->read($response, self::MAX_DATA_BYTES, $deadline) : null;

            if ($body === null) {
                throw BookCatalogueUnavailableException::make();
            }

            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            $this->warn(self::DATA_HOST, $status, $e instanceof BookCatalogueUnavailableException ? null : $e);

            throw BookCatalogueUnavailableException::make();
        }

        if (! is_array($data)) {
            $this->warn(self::DATA_HOST, $status, null);

            throw BookCatalogueUnavailableException::make();
        }

        $entry = $data['ISBN:'.$isbn->value] ?? null;

        if (! is_array($entry)) {
            return null;
        }

        $title = $this->clean($entry['title'] ?? null, ItemDetails::NAME_MAX_LENGTH);

        return $title === '' ? null : new BookDTO(
            title: $title,
            authors: $this->names($entry['authors'] ?? null, self::MAX_AUTHORS),
            publishers: $this->names($entry['publishers'] ?? null, self::MAX_PUBLISHERS),
        );
    }

    public function cover(Barcode $isbn): ?BookCoverDTO
    {
        $url = sprintf(self::COVER_URL, $isbn->value);

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            $status = null;

            try {
                $deadline = $this->deadline();
                $response = $this->request($url, 'image/jpeg, image/png');
                $status = $response->status();

                if (in_array($status, self::REDIRECT_STATUSES, true)) {
                    $next = $this->redirectTarget($url, $response->header('Location'));

                    if ($next === null || $hop === self::MAX_REDIRECTS) {
                        $this->warn($host, $status, null);

                        return null;
                    }

                    $url = $next;

                    continue;
                }

                // No cover for the book: nothing went wrong
                if ($status === 404) {
                    return null;
                }

                $bytes = $status === 200 ? $this->read($response, self::MAX_COVER_BYTES, $deadline) : null;
            } catch (Throwable $e) {
                $this->warn($host, $status, $e);

                return null;
            }

            $cover = $bytes === null ? null : $this->image($bytes);

            if (! $cover instanceof BookCoverDTO) {
                $this->warn($host, $status, null);
            }

            return $cover;
        }

        return null;
    }

    /**
     * One request: no redirect followed, no cookie, nothing but the URL sent
     */
    private function request(string $url, string $accept): Response
    {
        return Http::timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::TIMEOUT_SECONDS)
            ->withoutRedirecting()
            ->withOptions(['cookies' => false, 'stream' => true])
            ->accept($accept)
            ->get($url);
    }

    /**
     * When a request must be over: TIMEOUT_SECONDS from its start, the body included. Guzzle's
     * timeout bounds each read of a streamed body, not the whole of it.
     */
    private function deadline(): CarbonImmutable
    {
        return CarbonImmutable::now()->addSeconds(self::TIMEOUT_SECONDS);
    }

    /**
     * The body, or null when it is longer than allowed or not all in by the deadline: read in
     * pieces, so a huge or trickling answer is never waited for or held whole
     */
    private function read(Response $response, int $maxBytes, CarbonImmutable $deadline): ?string
    {
        $length = $response->header('Content-Length');

        if (is_numeric($length) && (int) $length > $maxBytes) {
            return null;
        }

        $stream = $response->toPsrResponse()->getBody();
        $body = '';

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        while (! $stream->eof()) {
            $body .= $stream->read(65536);

            if (strlen($body) > $maxBytes || CarbonImmutable::now()->greaterThan($deadline)) {
                $stream->close();

                return null;
            }
        }

        return $body;
    }

    /**
     * Where a redirect points, when it may be followed: https on its default port, no user
     * information, one of the cover hosts. A path alone stays on the same host.
     */
    private function redirectTarget(string $from, string $location): ?string
    {
        $location = trim($location);

        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            $location = 'https://'.parse_url($from, PHP_URL_HOST).$location;
        }

        $parts = parse_url($location);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        // Hosts are compared without capitals; anything else (a final dot, a suffix) is another host
        $host = strtolower($parts['host'] ?? '');

        if (! array_any(self::COVER_HOSTS, static fn (string $pattern): bool => preg_match($pattern, $host) === 1)) {
            return null;
        }

        // Rebuilt from what was checked: no fragment, the host as it was matched
        return 'https://'.$host.($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * A JPEG or a PNG by what its bytes are, never by what the server says it sends
     */
    private function image(string $bytes): ?BookCoverDTO
    {
        if ($bytes === '') {
            return null;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $size = @getimagesizefromstring($bytes);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return match (true) {
            $mime === 'image/jpeg' && $size[2] === IMAGETYPE_JPEG => new BookCoverDTO($bytes, 'jpg'),
            $mime === 'image/png' && $size[2] === IMAGETYPE_PNG => new BookCoverDTO($bytes, 'png'),
            default => null,
        };
    }

    /**
     * The names in a list of `{"name": …}`, cleaned, the empty ones left out
     *
     * @return list<string>
     */
    private function names(mixed $entries, int $max): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $names = [];

        foreach ($entries as $entry) {
            $name = is_array($entry) ? $this->clean($entry['name'] ?? null, self::MAX_NAME_LENGTH) : '';

            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }

            if (count($names) === $max) {
                break;
            }
        }

        return $names;
    }

    /**
     * Plain text on one line: control and format characters (bidi included) out, runs of
     * spaces as one, cut to $max characters
     */
    private function clean(mixed $text, int $max): string
    {
        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')) {
            return '';
        }

        $text = (string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $text);
        $text = (string) preg_replace('/\p{Cf}+/u', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return trim(mb_substr($text, 0, $max));
    }

    private function warn(string $host, ?int $status, ?Throwable $e): void
    {
        Log::warning('[Inventory] Open Library could not be read; nothing was filled from it.', [
            'host' => $host,
            'status' => $status,
            'exception' => $e instanceof Throwable ? $e::class : null,
        ]);
    }
}
