<div class="mb-6">
    <x-plugins.webhook-url :url="route('api.plugins.webhook', ['plugin' => $plugin])">
        <flux:description class="mt-2">POST an image (PNG or BMP) to this URL to update the displayed image.</flux:description>
    </x-plugins.webhook-url>

    <flux:callout variant="warning" icon="exclamation-circle" class="mt-4">
        <flux:callout.text>
            Images must be posted in a format that can directly be read by the device. You need to take care of image
            format, dithering, and bit-depth. Check device logs if the image is not shown.</flux:callout.text>
    </flux:callout>
</div>
