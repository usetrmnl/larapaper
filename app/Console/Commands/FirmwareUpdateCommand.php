<?php

namespace App\Console\Commands;

use App\Enums\FirmwareModel;
use App\Models\Device;
use App\Models\Firmware;
use Illuminate\Console\Command;

use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;

class FirmwareUpdateCommand extends Command
{
    protected $signature = 'trmnl:firmware:update';

    protected $description = 'Command description';

    public function handle(): void
    {
        $checkFirmware = select(
            label: 'Check for new firmware?',
            options: [
                'check' => 'Check. Devices will download binary from the original source.',
                'download' => 'Check & Download. Devices will download binary from BYOS.',
                'no' => 'Do not check.',
            ],
        );

        if ($checkFirmware !== 'no') {
            $this->call('trmnl:firmware:check', [
                '--download' => $checkFirmware === 'download',
            ]);
        }

        $firmwareModel = select(
            label: 'Which device model? (OTA updates are for TRMNL devices only)',
            options: FirmwareModel::options(),
        );

        $this->warn('OTA firmware updates are currently available only for TRMNL devices. Applying firmware to other device models may break your device.');

        $firmwareOptions = Firmware::query()
            ->forModel($firmwareModel)
            ->orderedForSelection()
            ->get()
            ->mapWithKeys(fn (Firmware $firmware): array => [
                $firmware->id => $firmware->version_tag.($firmware->latest ? ' (Latest)' : ''),
            ]);

        if ($firmwareOptions->isEmpty()) {
            $this->error("No firmware found for model [{$firmwareModel}]. Run trmnl:firmware:check first.");

            return;
        }

        $firmwareVersion = select(
            label: 'Update to which version?',
            options: $firmwareOptions->all(),
        );

        $devices = multiselect(
            label: 'Which devices should be updated?',
            options: [
                'all' => 'ALL Devices',
                ...Device::whereNull('firmware_target')->get()->mapWithKeys(fn ($device): array =>
                    // without _ returns index
                    ["_$device->id" => "$device->name (Current version: $device->last_firmware_version)"])->toArray(),
            ],
            scroll: 10
        );

        if ($devices === []) {
            $this->error('No devices selected. Aborting.');

            return;
        }

        if (in_array('all', $devices)) {
            $devices = Device::whereNull('firmware_target')->pluck('id')->toArray();
        } else {
            $devices = array_map(fn ($selected): int => (int) str_replace('_', '', $selected), $devices);
        }

        foreach ($devices as $deviceId) {
            if (Device::whereKey($deviceId)->whereNull('firmware_target')->update(['update_firmware_id' => $firmwareVersion])) {
                $this->info("Device with id [$deviceId] will update firmware on next request.");
            }
        }
    }
}
