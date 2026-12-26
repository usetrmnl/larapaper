<?php

namespace App\Http\Controllers\Api\Firmware;

use App\Actions\Api\ResolveDeviceByApiKey;
use App\Actions\Api\RunDeviceDisplayCycle;
use App\Actions\Api\UpdateDeviceTelemetry;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\DeviceScreenFilename;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DisplayController extends Controller
{
    public function __construct(
        private readonly ResolveDeviceByApiKey $resolveDevice,
        private readonly UpdateDeviceTelemetry $updateTelemetry,
        private readonly RunDeviceDisplayCycle $runDisplayCycle,
        private readonly DeviceScreenFilename $screenFilename,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $device = $this->resolveDevice->handle($request, autoAssign: true);

        if (! $device) {
            return response()->json([
                'message' => 'MAC Address not registered (or not set), or invalid access token',
            ], 404);
        }

        $this->updateTelemetry->handle($request, $device);

        $specialFunction = $this->requestedSpecialFunction($request, $device);
        $cycle = $this->runDisplayCycle->handle($device, $specialFunction);

        $imagePath = $cycle['image_path'];
        $refreshTimeOverride = $cycle['refresh_time_override'];

        $response = [
            'status' => 0,
            'image_url' => $imagePath ? Storage::disk('public')->url($imagePath) : null,
            'filename' => $this->screenFilename->make(
                $imagePath,
                $cycle['screen_identity'],
                $cycle['screen_prefix'],
            ),
            'refresh_rate' => $refreshTimeOverride ?? $device->default_refresh_interval,
            'reset_firmware' => false,
            'update_firmware' => $device->update_firmware,
            'firmware_url' => $device->firmware_url,
            'special_function' => $device->special_function ?? 'sleep',
            'maximum_compatibility' => $device->maximum_compatibility,
        ];

        // The firmware only acts on a special function when `action` confirms it. It takes the
        // previous screen as "guest_mode": "rewind" would redraw a local file it never writes.
        $action = match ($specialFunction) {
            'rewind' => 'guest_mode',
            'sleep', 'add_wifi' => $specialFunction,
            default => null,
        };

        if ($action !== null) {
            $response['action'] = $action;
        }

        if (config('services.trmnl.image_url_timeout')) {
            $response['image_url_timeout'] = config('services.trmnl.image_url_timeout');
        }

        if ($device->update_firmware) {
            $device->resetUpdateFirmwareFlag();
        }

        return response()->json($response);
    }

    /**
     * The firmware sends the function's name, or "true" for the one assigned to the button.
     */
    private function requestedSpecialFunction(Request $request, Device $device): ?string
    {
        $specialFunction = $request->header('special_function');

        return $specialFunction === 'true' ? $device->special_function ?? 'sleep' : $specialFunction;
    }
}
