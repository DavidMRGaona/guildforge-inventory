<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Barcode;

use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Inventory\Application\DTOs\Barcode\BarcodeLookupResultDTO;
use Modules\Inventory\Application\DTOs\Barcode\BookCoverDTO;
use Modules\Inventory\Application\DTOs\Barcode\BookDTO;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Application\Services\BookCatalogueInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\BarcodeLookupOutcome;
use Modules\Inventory\Domain\Exceptions\BookCatalogueUnavailableException;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Throwable;

final readonly class BarcodeLookup implements BarcodeLookupInterface
{
    private const int DECAY_SECONDS = 60;

    public function __construct(
        private ItemRepositoryInterface $items,
        private BookCatalogueInterface $books,
        private RateLimiter $limiter,
        private TimezoneServiceInterface $timezones,
    ) {}

    public function lookUp(string $typed, string $actorId, ?string $exceptItemId = null): BarcodeLookupResultDTO
    {
        $barcode = Barcode::tryFrom($typed);

        if (! $barcode instanceof Barcode) {
            return new BarcodeLookupResultDTO(BarcodeLookupOutcome::Invalid);
        }

        if (! $this->allowed($actorId)) {
            return new BarcodeLookupResultDTO(BarcodeLookupOutcome::Limited, $barcode->value);
        }

        $item = $this->items->findLatestWithBarcode($barcode->value, $exceptItemId);

        if ($item instanceof InventoryItem) {
            return new BarcodeLookupResultDTO(BarcodeLookupOutcome::ExistingItem, $barcode->value, item: $item);
        }

        if (! $barcode->isIsbn()) {
            return new BarcodeLookupResultDTO(BarcodeLookupOutcome::NotFound, $barcode->value);
        }

        try {
            $book = $this->books->find($barcode);
        } catch (BookCatalogueUnavailableException) {
            return new BarcodeLookupResultDTO(BarcodeLookupOutcome::Unavailable, $barcode->value);
        }

        return $book instanceof BookDTO
            ? new BarcodeLookupResultDTO(BarcodeLookupOutcome::Book, $barcode->value, book: $book)
            : new BarcodeLookupResultDTO(BarcodeLookupOutcome::NotFound, $barcode->value);
    }

    public function coverFor(string $typed, string $actorId): ?string
    {
        $barcode = Barcode::tryFrom($typed);

        if (! $barcode instanceof Barcode || ! $barcode->isIsbn() || ! $this->allowed($actorId)) {
            return null;
        }

        $cover = $this->books->cover($barcode);

        if (! $cover instanceof BookCoverDTO) {
            return null;
        }

        // Where the panel uploads photos, named by its content, never by anything the catalogue said
        $path = self::COVER_FOLDER
            .$this->timezones->today()->format('Y/m')
            .'/'.Str::uuid()->toString().'.'.$cover->extension;

        try {
            return Storage::disk('images')->put($path, $cover->bytes) ? $path : null;
        } catch (Throwable $e) {
            Log::warning('[Inventory] A book cover could not be stored; the item was saved without it.', [
                'exception' => $e::class,
            ]);

            return null;
        }
    }

    /**
     * Counted first, decided after: two requests at once never both slip past the limit
     */
    private function allowed(string $actorId): bool
    {
        return $this->limiter->hit('inventory:barcode-lookups:'.$actorId, self::DECAY_SECONDS) <= self::MAX_PER_MINUTE;
    }
}
