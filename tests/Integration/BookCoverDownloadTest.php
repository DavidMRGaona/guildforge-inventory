<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Tests\Support\SlowResponses;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The cover of a book, fetched only when the item is saved: from Open Library's covers, through
 * the archive it sends to and no other host, 2 MB at most, a JPEG or a PNG by its content, and
 * stored where the panel stores photos, under a name of its own
 */
final class BookCoverDownloadTest extends ModuleTestCase
{
    use SlowResponses;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private const string COVER_URL = 'https://covers.openlibrary.org/b/isbn/9788445071793-L.jpg?default=false';

    private const string ARCHIVE_URL = 'https://archive.org/download/l_covers_0015/l_covers_0015_15.zip/0015152634-L.jpg';

    private const string MIRROR_URL = 'https://ia600603.us.archive.org/view_archive.php?archive=/25/items/l_covers_0015/l_covers_0015_15.zip&file=0015152634-L.jpg';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('images');
        $this->travelTo('2026-12-15 10:00:00');
    }

    public function test_a_jpeg_cover_is_followed_through_the_archive_and_stored_with_a_name_of_its_own(): void
    {
        $this->fakeCover($this->jpeg());

        $path = $this->lookup()->coverFor('978-84-450-7179-3', 'actor');

        $this->assertNotNull($path);
        $this->assertMatchesRegularExpression('#^inventory/items/2026/12/[0-9a-f-]{36}\.jpg$#D', $path);
        Storage::disk('images')->assertExists($path);
        $this->assertSame($this->jpeg(), Storage::disk('images')->get($path));
        Http::assertSentCount(3);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::COVER_URL && ! $request->hasHeader('Cookie'));
    }

    public function test_a_png_cover_is_stored_as_a_png_whatever_the_server_calls_it(): void
    {
        $this->fakeCover($this->png(), contentType: 'image/jpeg');

        $path = (string) $this->lookup()->coverFor('9788445071793', 'actor');

        $this->assertStringEndsWith('.png', $path);
        Storage::disk('images')->assertExists($path);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedBodies(): array
    {
        return [
            'a web page' => ['<html><body>Hola</body></html>'],
            'a GIF' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"],
            'a JPEG header and nothing else' => ["\xFF\xD8\xFF\xE0garbage"],
            'empty' => [''],
        ];
    }

    #[DataProvider('refusedBodies')]
    public function test_anything_but_a_jpeg_or_a_png_is_refused(string $body): void
    {
        $this->fakeCover($body);

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    public function test_a_cover_over_two_megabytes_is_refused(): void
    {
        $this->fakeCover($this->jpeg().str_repeat("\0", 2 * 1024 * 1024));

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    public function test_a_redirect_to_any_other_host_is_never_followed(): void
    {
        Http::fake([
            'https://covers.openlibrary.org/*' => Http::response('', 302, ['Location' => 'https://archive.org.evil.example/a.jpg']),
            'https://archive.org.evil.example/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'evil.example'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedLocations(): array
    {
        return [
            'plain http' => ['http://archive.org/download/a.jpg'],
            'another port' => ['https://archive.org:8443/download/a.jpg'],
            'user info' => ['https://user@archive.org/download/a.jpg'],
            'a mirror that is not one' => ['https://iaX.us.archive.org/a.jpg'],
            'a host inside the archive' => ['https://evil.archive.org/a.jpg'],
            'a mirror name with a suffix' => ['https://ia1.us.archive.org.evil.com/a.jpg'],
            'the covers host with a suffix' => ['https://covers.openlibrary.org.evil.com/a.jpg'],
            'no host' => ['//'],
            'a host alone, without a scheme' => ['//archive.org/download/a.jpg'],
            'a host ending in a dot' => ['https://archive.org./download/a.jpg'],
            'no Location at all' => [''],
            'http with the covers host' => ['http://covers.openlibrary.org/b/id/1-L.jpg'],
        ];
    }

    #[DataProvider('refusedLocations')]
    public function test_a_redirect_is_checked_before_it_is_followed(string $location): void
    {
        Http::fake(['https://covers.openlibrary.org/*' => Http::response('', 302, ['Location' => $location])]);

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        Http::assertSentCount(1);
    }

    public function test_a_path_alone_stays_on_the_same_host_and_a_host_in_capitals_is_the_same_host(): void
    {
        Http::fake(fn (Request $request) => match ($request->url()) {
            self::COVER_URL => Http::response('', 302, ['Location' => '/b/id/1-L.jpg']),
            'https://covers.openlibrary.org/b/id/1-L.jpg' => Http::response('', 302, ['Location' => 'https://ARCHIVE.ORG/download/a.jpg']),
            'https://archive.org/download/a.jpg' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
            default => Http::response('', 500),
        });

        $this->assertNotNull($this->lookup()->coverFor('9788445071793', 'actor'));
        Http::assertSentCount(3);
    }

    public function test_a_cover_that_trickles_in_past_three_seconds_is_dropped(): void
    {
        Http::fake(['https://covers.openlibrary.org/*' => $this->slowResponse(str_split($this->jpeg(), 64), 'image/jpeg')]);

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    public function test_redirects_stop_after_three(): void
    {
        Http::fake([
            'https://covers.openlibrary.org/*' => Http::response('', 302, ['Location' => self::ARCHIVE_URL]),
            'https://archive.org/*' => Http::response('', 302, ['Location' => 'https://archive.org/download/again.jpg']),
        ]);

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        Http::assertSentCount(4);
    }

    public function test_a_book_without_a_cover_or_a_failing_service_gives_none(): void
    {
        $log = Log::spy();
        $calls = 0;
        Http::fake(['https://covers.openlibrary.org/*' => static function () use (&$calls) {
            return ++$calls === 1 ? Http::response('', 404) : throw new ConnectionException('timed out');
        }]);

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));

        $this->assertSame([], Storage::disk('images')->allFiles());
        $log->shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context): bool => array_keys($context) === ['host', 'status', 'exception']);
    }

    public function test_only_a_book_has_a_cover(): void
    {
        Http::fake();

        $this->assertNull($this->lookup()->coverFor('8436990364051', 'actor'));
        $this->assertNull($this->lookup()->coverFor('no es un código', 'actor'));
        Http::assertNothingSent();
    }

    public function test_a_cover_counts_towards_the_limit_of_lookups(): void
    {
        $this->fakeCover($this->jpeg());

        for ($i = 0; $i < BarcodeLookupInterface::MAX_PER_MINUTE; $i++) {
            $this->lookup()->lookUp('8436990364051', 'actor');
        }

        $this->assertNull($this->lookup()->coverFor('9788445071793', 'actor'));
        Http::assertNothingSent();
    }

    private function fakeCover(string $body, string $contentType = 'image/jpeg'): void
    {
        Http::fake([
            'https://covers.openlibrary.org/*' => Http::response('', 302, ['Location' => self::ARCHIVE_URL]),
            'https://archive.org/*' => Http::response('', 302, ['Location' => self::MIRROR_URL]),
            'https://ia600603.us.archive.org/*' => Http::response($body, 200, ['Content-Type' => $contentType]),
        ]);
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(8, 12);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(8, 12);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function lookup(): BarcodeLookupInterface
    {
        return $this->app->make(BarcodeLookupInterface::class);
    }
}
