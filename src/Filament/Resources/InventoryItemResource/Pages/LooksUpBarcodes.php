<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use App\Filament\Impersonation\ReadsOnly;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Inventory\Application\DTOs\Barcode\BarcodeLookupResultDTO;
use Modules\Inventory\Application\DTOs\Barcode\BookDTO;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Application\Services\ItemPhotoFilesInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\BarcodeLookupOutcome;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Throwable;

/**
 * «Código de barras» on the create and edit pages. A code read by the camera
 * (`lookUpBarcode`) or typed (the field calls `barcodeTyped`) is looked up on the server: an
 * item that already has it, else what Open Library says of a book. What it found is only
 * offered («fillFromBarcode»), never written without the person accepting it, and stays
 * editable; a book's cover is fetched only when the item is saved. Who may look is checked on
 * every call: the page was opened by someone who could, the call may come later.
 */
trait LooksUpBarcodes
{
    /**
     * What the last code found, set by the server only: what «fillFromBarcode» offers
     *
     * @var array{kind: 'item', itemId: string, name: string}|array{kind: 'book', title: string, authors: list<string>, publishers: list<string>}|null
     */
    #[Locked]
    public ?array $barcodeSuggestion = null;

    /** Whether saving fetches the book's cover: set by the server when a book filled the form */
    #[Locked]
    public bool $fetchBookCover = false;

    /**
     * The photo copied from another item with the same code, set by the server only: the one
     * path besides the record's own and an upload that the photo field accepts
     */
    #[Locked]
    public ?string $copiedBarcodePhoto = null;

    /**
     * Whether the signed-in account may write what this page writes, asked again on every call
     */
    abstract protected function mayLookUpBarcodes(): bool;

    /**
     * The item being edited, never offered to itself
     */
    abstract protected function barcodeLookupExceptItemId(): ?string;

    /**
     * The photo the item holds as stored, null when adding one
     */
    abstract protected function photoOnRecord(): ?string;

    /**
     * A code the camera read: written into the field, then looked up as a typed one. Only a
     * lookup, as typing in the field is, so a read-only impersonation lets it through too
     */
    #[ReadsOnly]
    public function lookUpBarcode(string $code): void
    {
        $this->authorizeBarcodeLookup();
        $this->data['barcode'] = mb_substr($code, 0, Barcode::MAX_TYPED_LENGTH);
        $this->barcodeTyped($this->data['barcode']);
    }

    /**
     * The field changed: an empty one only forgets what an earlier code offered
     */
    public function barcodeTyped(mixed $state): void
    {
        $this->authorizeBarcodeLookup();
        $this->barcodeSuggestion = null;
        $this->fetchBookCover = false;

        if (! is_string($state) || trim($state) === '') {
            return;
        }

        $result = app(BarcodeLookupInterface::class)->lookUp($state, $this->barcodeActorId(), $this->barcodeLookupExceptItemId());

        if ($result->barcode !== null) {
            $this->data['barcode'] = $result->barcode;
        }

        $this->answerBarcodeLookup($result);
    }

    /**
     * The scanner could not load in the browser: typing still works
     */
    #[ReadsOnly]
    public function scannerUnavailable(): void
    {
        $this->notifyBarcode('warning', 'scanner_unavailable');
    }

    /**
     * «Copiar los datos» / «Rellenar»: what the last code found, into the form
     */
    public function fillFromBarcodeAction(): Action
    {
        return Action::make('fillFromBarcode')
            ->modalHeading(fn (): string => InventoryItemResource::text(match ($this->barcodeSuggestion['kind'] ?? null) {
                'item' => 'barcode.item_heading',
                default => 'barcode.book_heading',
            }))
            ->modalDescription(fn (): string => $this->barcodeSuggestionDescription())
            ->modalSubmitActionLabel(fn (): string => InventoryItemResource::text(($this->barcodeSuggestion['kind'] ?? null) === 'item'
                ? 'barcode.item_submit'
                : 'barcode.book_submit'))
            ->modalWidth('lg')
            ->action(function (): void {
                $this->authorizeBarcodeLookup();
                $this->applyBarcodeSuggestion();
            });
    }

    /**
     * Saves through $save what the barcode brought. A photo copied from another item is kept only
     * while some item still uses it: once none does, the file may have been deleted, so it is
     * dropped with a notice instead of being saved as a path to nothing. The book's cover is
     * fetched now, when a book filled the form and no photo was chosen, so a form left unsaved
     * uploads nothing; one that cannot be fetched only says so, and one fetched for a save that
     * then fails is deleted again. So is a photo uploaded for a save the service refuses: the field
     * stored it when the form was read, and its folder is hidden from the media library, so nobody
     * else ever would.
     *
     * @template T
     *
     * @param  array<string, mixed>  $data
     * @param  Closure(array<string, mixed>): T  $save
     * @return T
     */
    protected function saveWithBarcodeData(array $data, Closure $save): mixed
    {
        $copied = $this->copiedBarcodePhoto;

        if ($copied !== null && ($data['image_public_id'] ?? null) === $copied && ! app(ItemRepositoryInterface::class)->anyWithPhoto($copied)) {
            $data['image_public_id'] = null;
            $this->notifyBarcode('warning', 'copied_photo_gone');
        }

        $cover = null;

        if ($this->fetchBookCover && ! is_string($data['image_public_id'] ?? null) && is_string($data['barcode'] ?? null)) {
            $cover = app(BarcodeLookupInterface::class)->coverFor($data['barcode'], $this->barcodeActorId());

            if ($cover === null) {
                $this->notifyBarcode('warning', 'cover_failed');
            } else {
                $data['image_public_id'] = $cover;
            }
        }

        try {
            $saved = $save($data);
        } catch (Throwable $e) {
            $photos = app(ItemPhotoFilesInterface::class);

            if ($cover !== null) {
                $photos->deleteWhenUnused($cover);
            }

            $this->discardUnsavedUpload($data['image_public_id'] ?? null, $cover, $photos);

            throw $e;
        }

        $this->fetchBookCover = false;

        return $saved;
    }

    /**
     * A photo the field stored for a save that did not happen: deleted unless something uses it
     * (the item's own and the copied one never are, so they are left alone), and the field gets
     * the item's own photo back, or none, so the next save does not send a path it would refuse
     */
    private function discardUnsavedUpload(mixed $photo, ?string $cover, ItemPhotoFilesInterface $photos): void
    {
        $own = $this->photoOnRecord();

        if (! is_string($photo) || $photo === '' || $photo === $own || $photo === $cover || $photo === $this->copiedBarcodePhoto) {
            return;
        }

        $photos->deleteWhenUnused($photo);
        $this->data['image_public_id'] = $own === null ? [] : [(string) Str::uuid() => $own];

        Notification::make()
            ->warning()
            ->title(InventoryItemResource::text('photo.discarded_title'))
            ->body(InventoryItemResource::text('photo.discarded_body'))
            ->send();
    }

    private function answerBarcodeLookup(BarcodeLookupResultDTO $result): void
    {
        switch ($result->outcome) {
            case BarcodeLookupOutcome::Invalid:
                throw ValidationException::withMessages(['data.barcode' => InventoryItemResource::text('validation.barcode')]);
            case BarcodeLookupOutcome::ExistingItem:
                /** @var InventoryItem $item */
                $item = $result->item;
                $this->barcodeSuggestion = ['kind' => 'item', 'itemId' => $item->id, 'name' => $item->details->name];
                $this->mountAction('fillFromBarcode');

                return;
            case BarcodeLookupOutcome::Book:
                $book = $result->book;

                if ($book instanceof BookDTO) {
                    $this->barcodeSuggestion = ['kind' => 'book', 'title' => $book->title, 'authors' => $book->authors, 'publishers' => $book->publishers];
                    $this->mountAction('fillFromBarcode');
                }

                return;
            case BarcodeLookupOutcome::Limited:
                $this->notifyBarcode('warning', 'limited');

                return;
            case BarcodeLookupOutcome::Unavailable:
                $this->notifyBarcode('warning', 'unavailable');

                return;
            case BarcodeLookupOutcome::NotFound:
                $this->notifyBarcode('info', 'not_found');

                return;
        }
    }

    private function applyBarcodeSuggestion(): void
    {
        $suggestion = $this->barcodeSuggestion;
        $this->barcodeSuggestion = null;

        if (($suggestion['kind'] ?? null) === 'item') {
            $this->copyFromItem($suggestion['itemId']);

            return;
        }

        if (($suggestion['kind'] ?? null) === 'book') {
            $this->data['name'] = mb_substr($suggestion['title'], 0, ItemDetails::NAME_MAX_LENGTH);
            $this->data['description'] = mb_substr($this->bookDescription($suggestion['authors'], $suggestion['publishers']), 0, ItemDetails::DESCRIPTION_MAX_LENGTH);
            // A photo already chosen wins: the cover only comes for an item without one
            $this->fetchBookCover = ! $this->formHasPhoto();
        }
    }

    /**
     * Name, category, description and photo of the item, read again now: the photo is the same
     * stored file, shared, and kept while any item uses it
     */
    private function copyFromItem(string $itemId): void
    {
        $item = app(ItemRepositoryInterface::class)->find($itemId);
        $current = is_string($this->data['barcode'] ?? null) ? Barcode::tryFrom($this->data['barcode']) : null;

        // Deleted meanwhile, or the code was changed since it was offered
        if ($item === null || ! $current instanceof Barcode || $item->details->barcode?->value !== $current->value) {
            $this->notifyBarcode('warning', 'item_gone');

            return;
        }

        $this->data['name'] = $item->details->name;
        $this->data['category_id'] = $item->details->categoryId;
        $this->data['description'] = $item->details->description;

        if ($item->details->imagePublicId !== null) {
            // As the upload field holds a stored file
            $this->copiedBarcodePhoto = $item->details->imagePublicId;
            $this->data['image_public_id'] = [(string) Str::uuid() => $item->details->imagePublicId];
            $this->fetchBookCover = false;
        }
    }

    private function barcodeSuggestionDescription(): string
    {
        $suggestion = $this->barcodeSuggestion;

        if (($suggestion['kind'] ?? null) === 'item') {
            return InventoryItemResource::text('barcode.item_description', ['name' => $suggestion['name']]);
        }

        if (($suggestion['kind'] ?? null) === 'book') {
            return InventoryItemResource::text($this->formHasPhoto() ? 'barcode.book_description' : 'barcode.book_description_with_cover', [
                'title' => $suggestion['title'],
                'details' => $this->bookDetailsSentence($suggestion['authors'], $suggestion['publishers']),
            ]);
        }

        return '';
    }

    /**
     * @param  list<string>  $authors
     * @param  list<string>  $publishers
     */
    private function bookDescription(array $authors, array $publishers): string
    {
        $lines = [];

        if ($authors !== []) {
            $lines[] = InventoryItemResource::text('barcode.book_authors', ['names' => implode(', ', $authors)]);
        }

        if ($publishers !== []) {
            $lines[] = InventoryItemResource::text('barcode.book_publishers', ['names' => implode(', ', $publishers)]);
        }

        return implode("\n", $lines);
    }

    /**
     * The same lines as sentences, for the dialog, which shows them on one line
     *
     * @param  list<string>  $authors
     * @param  list<string>  $publishers
     */
    private function bookDetailsSentence(array $authors, array $publishers): string
    {
        $description = $this->bookDescription($authors, $publishers);

        return $description === '' ? '' : str_replace("\n", '. ', $description).'. ';
    }

    private function formHasPhoto(): bool
    {
        $photo = $this->data['image_public_id'] ?? null;

        return is_string($photo) ? $photo !== '' : is_array($photo) && $photo !== [];
    }

    private function authorizeBarcodeLookup(): void
    {
        abort_unless($this->mayLookUpBarcodes(), 403);
    }

    private function barcodeActorId(): string
    {
        $id = auth()->id();

        return is_string($id) ? $id : '';
    }

    private function notifyBarcode(string $status, string $key): void
    {
        Notification::make()
            ->status($status)
            ->title(InventoryItemResource::text('barcode.'.$key.'_title'))
            ->body(InventoryItemResource::text('barcode.'.$key.'_body'))
            ->send();
    }
}
