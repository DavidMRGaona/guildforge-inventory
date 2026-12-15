{{-- The scanner of «Código de barras»: its texts for the dialog it opens, and its script, which only
     opens the camera when «Escanear» is pressed. Without the script the field still takes a typed code. --}}
<div hidden data-inventory-barcode-scanner="{{ json_encode($texts, JSON_THROW_ON_ERROR) }}"></div>
@if ($script !== null)
    <script type="module" src="{{ $script }}"></script>
@endif
