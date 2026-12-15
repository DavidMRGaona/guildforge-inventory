<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Domain\Enums\BarcodeLookupOutcome;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\SlowResponses;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Reading or typing a code: an item that already has it first, then, for a book, Open Library,
 * asked only for the number, on its one host, briefly and without cookies. A failure never
 * stops anything: it only says so.
 */
final class BarcodeLookupTest extends ModuleTestCase
{
    use CreatesInventoryItems;
    use SlowResponses;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private const string BOOK_URL = 'https://openlibrary.org/api/books?bibkeys=ISBN:9788445071793&format=json&jscmd=data';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_a_malformed_code_is_refused_without_asking_anybody(): void
    {
        Http::fake();

        $result = $this->lookup()->lookUp('9788445071794', 'actor');

        $this->assertSame(BarcodeLookupOutcome::Invalid, $result->outcome);
        $this->assertNull($result->barcode);
        Http::assertNothingSent();
    }

    public function test_an_item_with_the_code_is_offered_first(): void
    {
        Http::fake();
        $this->anItem(['name' => 'Primera copia', 'barcode' => '9788445071793', 'created_at' => now()->subDay()]);
        $latest = $this->anItem(['name' => 'Segunda copia', 'barcode' => '9788445071793', 'description' => 'Tapa dura', 'image_public_id' => 'inventory/items/2026/06/a.jpg']);

        $result = $this->lookup()->lookUp('978-84-450-7179-3', 'actor');

        $this->assertSame(BarcodeLookupOutcome::ExistingItem, $result->outcome);
        $this->assertSame('9788445071793', $result->barcode);
        $this->assertSame($latest->id, $result->item?->id);
        $this->assertSame('Tapa dura', $result->item->details->description);
        $this->assertSame('inventory/items/2026/06/a.jpg', $result->item->details->imagePublicId);
        Http::assertNothingSent();
    }

    public function test_the_item_being_edited_is_not_offered_to_itself(): void
    {
        $this->fakeBook(['title' => 'El libro']);
        $own = $this->anItem(['barcode' => '9788445071793']);

        $result = $this->lookup()->lookUp('9788445071793', 'actor', exceptItemId: $own->id);

        $this->assertSame(BarcodeLookupOutcome::Book, $result->outcome);
    }

    public function test_a_book_is_looked_up_in_open_library_by_its_number_alone(): void
    {
        $this->fakeBook([
            'title' => 'Manual del jugador',
            'authors' => [['name' => 'Ana Autora'], ['name' => 'Beto Autor']],
            'publishers' => [['name' => 'Editorial Ejemplo']],
            'url' => 'https://openlibrary.org/books/OL1M',
        ]);

        $result = $this->lookup()->lookUp('9788445071793', 'actor');

        $this->assertSame(BarcodeLookupOutcome::Book, $result->outcome);
        $this->assertSame('9788445071793', $result->barcode);
        $this->assertSame('Manual del jugador', $result->book?->title);
        $this->assertSame(['Ana Autora', 'Beto Autor'], $result->book->authors);
        $this->assertSame(['Editorial Ejemplo'], $result->book->publishers);
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::BOOK_URL
            && $request->method() === 'GET'
            && ! $request->hasHeader('Cookie')
            && $request->body() === '');
    }

    public function test_an_isbn_10_is_looked_up_as_its_isbn_13(): void
    {
        Http::fake(['https://openlibrary.org/*' => Http::response(['ISBN:9780306406157' => ['title' => 'Viejo']])]);

        $result = $this->lookup()->lookUp('0-306-40615-2', 'actor');

        $this->assertSame('Viejo', $result->book?->title);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'bibkeys=ISBN:9780306406157&'));
    }

    public function test_a_book_open_library_does_not_know_keeps_only_the_code(): void
    {
        Http::fake(['https://openlibrary.org/*' => Http::response([])]);

        $result = $this->lookup()->lookUp('9788445071793', 'actor');

        $this->assertSame(BarcodeLookupOutcome::NotFound, $result->outcome);
        $this->assertSame('9788445071793', $result->barcode);
    }

    public function test_a_book_without_a_title_keeps_only_the_code(): void
    {
        $this->fakeBook(['title' => '   ', 'authors' => [['name' => 'Ana']]]);

        $this->assertSame(BarcodeLookupOutcome::NotFound, $this->lookup()->lookUp('9788445071793', 'actor')->outcome);
    }

    public function test_a_code_that_is_no_book_is_never_sent_anywhere(): void
    {
        Http::fake();

        $result = $this->lookup()->lookUp('8436990364051', 'actor');

        $this->assertSame(BarcodeLookupOutcome::NotFound, $result->outcome);
        $this->assertSame('8436990364051', $result->barcode);
        Http::assertNothingSent();
    }

    public function test_texts_from_open_library_are_cleaned_and_cut_to_what_an_item_holds(): void
    {
        $this->fakeBook([
            'title' => "  Un\u{202E} título\u{0007} ".str_repeat('a', 300),
            'authors' => [['name' => "Ana\nAutora"], ['name' => ''], ['nope' => 'x'], 'texto'],
            'publishers' => [['name' => str_repeat('e', 400)]],
        ]);

        $book = $this->lookup()->lookUp('9788445071793', 'actor')->book;

        $this->assertNotNull($book);
        $this->assertSame(150, mb_strlen($book->title));
        $this->assertStringStartsWith('Un título a', $book->title);
        $this->assertSame(['Ana Autora'], $book->authors);
        $this->assertSame(200, mb_strlen($book->publishers[0]));
    }

    /**
     * @return array<string, array{\Closure(): mixed}>
     */
    public static function failures(): array
    {
        return [
            'not found' => [static fn () => Http::fake(['https://openlibrary.org/*' => Http::response('', 404)])],
            'server error' => [static fn () => Http::fake(['https://openlibrary.org/*' => Http::response('secret-body', 500)])],
            'timeout' => [static fn () => Http::fake(['https://openlibrary.org/*' => static fn () => throw new ConnectionException('cURL error 28: timed out')])],
            'broken JSON' => [static fn () => Http::fake(['https://openlibrary.org/*' => Http::response('{"ISBN:978', 200, ['Content-Type' => 'application/json'])])],
            'not an object' => [static fn () => Http::fake(['https://openlibrary.org/*' => Http::response('"texto"', 200)])],
            'too large' => [static fn () => Http::fake(['https://openlibrary.org/*' => Http::response('{"a":"'.str_repeat('x', 600_000).'"}', 200)])],
            'redirect' => [static fn () => Http::fake([
                'https://openlibrary.org/*' => Http::response('', 302, ['Location' => 'https://elsewhere.example/steal']),
                'https://elsewhere.example/*' => Http::response(['ISBN:9788445071793' => ['title' => 'Falso']]),
            ])],
        ];
    }

    /**
     * @param  \Closure(): mixed  $fake
     */
    #[DataProvider('failures')]
    public function test_any_failure_of_open_library_only_says_so(\Closure $fake): void
    {
        $fake();
        $log = Log::spy();

        $result = $this->lookup()->lookUp('9788445071793', 'actor');

        $this->assertSame(BarcodeLookupOutcome::Unavailable, $result->outcome);
        $this->assertSame('9788445071793', $result->barcode);
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'elsewhere.example'));
        $log->shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => array_keys($context) === ['host', 'status', 'exception']
            && $context['host'] === 'openlibrary.org'
            && ! str_contains((string) json_encode($context), 'secret-body')
            && ! str_contains((string) json_encode($context), 'timed out'));
    }

    public function test_book_data_that_trickle_in_past_three_seconds_are_dropped(): void
    {
        $body = (string) json_encode(['ISBN:9788445071793' => ['title' => 'Lento', 'notes' => str_repeat('x', 400)]]);
        Http::fake(['https://openlibrary.org/*' => $this->slowResponse(str_split($body, 100))]);

        $this->assertSame(BarcodeLookupOutcome::Unavailable, $this->lookup()->lookUp('9788445071793', 'actor')->outcome);
    }

    public function test_an_account_makes_twenty_lookups_a_minute_at_most(): void
    {
        $this->fakeBook(['title' => 'El libro']);

        for ($i = 0; $i < BarcodeLookupInterface::MAX_PER_MINUTE; $i++) {
            $this->assertSame(BarcodeLookupOutcome::Book, $this->lookup()->lookUp('9788445071793', 'actor')->outcome);
        }

        $limited = $this->lookup()->lookUp('9788445071793', 'actor');

        $this->assertSame(BarcodeLookupOutcome::Limited, $limited->outcome);
        $this->assertSame('9788445071793', $limited->barcode);
        Http::assertSentCount(BarcodeLookupInterface::MAX_PER_MINUTE);
        // Another account is not held back, and the limit ends with the minute
        $this->assertSame(BarcodeLookupOutcome::Book, $this->lookup()->lookUp('9788445071793', 'other')->outcome);
        $this->travel(61)->seconds();
        $this->assertSame(BarcodeLookupOutcome::Book, $this->lookup()->lookUp('9788445071793', 'actor')->outcome);
    }

    /**
     * @param  array<string, mixed>  $book
     */
    private function fakeBook(array $book): void
    {
        Http::fake(['https://openlibrary.org/*' => Http::response(['ISBN:9788445071793' => $book])]);
    }

    private function lookup(): BarcodeLookupInterface
    {
        return $this->app->make(BarcodeLookupInterface::class);
    }
}
