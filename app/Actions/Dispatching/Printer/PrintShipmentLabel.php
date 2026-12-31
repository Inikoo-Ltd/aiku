<?php

namespace App\Actions\Dispatching\Printer;

use App\Actions\Dispatching\Shipment\FetchShipmentLabel;
use App\Actions\OrgAction;
use App\Actions\Dispatching\Shipment\WithShipmentWorkAuthorisation;
use App\Actions\Traits\WithPrintNode;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobKindEnum;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\PackingBench;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\Dispatching\Shipment;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class PrintShipmentLabel extends OrgAction
{
    use WithShipmentWorkAuthorisation;
    use WithPrintNode;
    use WithChosenPrinter;

    private const int OWN_PRINTER = 0;

    private ?Shipment $shipment = null;

    /**
     * Comes out at the bench the delivery note is packed on, when that bench has a printer, and otherwise at the
     * person's own printer.
     *
     * @param  int|null  $packingBenchId  another bench for this print only, or OWN_PRINTER
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(Shipment $shipment, User $user, Command|null $command = null, ?int $packingBenchId = null): \Rawilk\Printing\Api\PrintNode\Resources\PrintJob|RedirectResponse
    {
        $printerId = $this->labelPrinterId($user, $this->packingBench($shipment, $packingBenchId));
        if ($printerId === null) {
            throw ValidationException::withMessages(['messages' => __('Preferred printer is not set or does not exist!')]);
        }
        $this->ensurePrinterIsOpenTo($user, $printerId);
        $this->ensureClientInitialized();

        $shipment = FetchShipmentLabel::run($shipment);

        if (!$shipment->label && !$shipment->combined_label_url) {
            throw ValidationException::withMessages([
                'messages' => __('The carrier has not given us the label for this shipment yet, please try again in a minute.'),
            ]);
        }

        try {
            if ($shipment->combined_label_url) {
                $command?->info('Printing printPdfFromPdfUri (Combined Label)');

                if ($shipment->shipper->api_shipper == 'dpd-sk') {
                    $res = $this->printPdfFromPdfUriDpdSk(
                        title: $shipment->tracking,
                        printId: $printerId,
                        pdfUri: $shipment->combined_label_url,
                        kind: PrintStationJobKindEnum::SHIPMENT_LABEL
                    );
                } else {
                    $res = $this->printPdfFromPdfUri(
                        title: $shipment->tracking,
                        printId: $printerId,
                        pdfUri: $shipment->combined_label_url,
                        kind: PrintStationJobKindEnum::SHIPMENT_LABEL
                    );
                }
            } elseif ($shipment->label && $shipment->label_type == ShipmentLabelTypeEnum::HTML) {
                $command?->info('Printing printRawBase64');
                $res = $this->printRawBase64(
                    title: $shipment->tracking,
                    printId: $printerId,
                    rawBase64: $shipment->label,
                    kind: PrintStationJobKindEnum::SHIPMENT_LABEL
                );
            } else {
                $command?->info('Printing printPdf');
                $res = $this->printPdf(
                    title: $shipment->tracking,
                    printId: $printerId,
                    pdfBase64: $shipment->label ?? '',
                    kind: PrintStationJobKindEnum::SHIPMENT_LABEL
                );
            }

            return $res;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $command?->error('Error printing shipment label: '.$e->getMessage());
            report($e);
            throw ValidationException::withMessages([
                'messages' => __('Check the printer and print it again.'),
            ]);
        }
    }

    private function packingBench(Shipment $shipment, ?int $packingBenchId): ?PackingBench
    {
        return match ($packingBenchId) {
            null              => $shipment->deliveryNotes()->first()?->packingBench,
            self::OWN_PRINTER => null,
            default           => PackingBench::find($packingBenchId),
        };
    }

    public function rules(): array
    {
        return [
            'packing_bench' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::when(
                    (int) $this->get('packing_bench') !== self::OWN_PRINTER,
                    Rule::exists('packing_benches', 'id')
                        ->where('warehouse_id', $this->shipment?->deliveryNotes()->value('warehouse_id'))
                        ->where('status', true)
                        ->whereNull('deleted_at')
                ),
            ],
        ];
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function afterValidator(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $user           = request()->user();
        $packingBenchId = $this->get('packing_bench');
        $packingBench   = $this->packingBench($this->shipment, $packingBenchId === null ? null : (int) $packingBenchId);
        $printerId      = $this->labelPrinterId($user, $packingBench);
        $existsPrinter  = $printerId && (PrintStationPrinter::takingOverFrom($printerId) || $this->isExistPrinter($printerId));
        if (!$existsPrinter) {
            throw ValidationException::withMessages([
                'messages' => $packingBench?->printsLabels()
                    ? __('The printer of bench :bench could not be found. Choose another place to print.', ['bench' => $packingBench->code])
                    : __('Preferred printer is not set or does not exist!'),
            ]);
        }

        $printByPrintNode = Arr::get($user->group->settings, 'printnode.print_by_printnode', false);
        if (!$printByPrintNode) {
            throw ValidationException::withMessages([
                'messages' => __('Print by Printnode is not enabled for your group!'),
            ]);
        }
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asController(Shipment $shipment, ActionRequest $request): \Rawilk\Printing\Api\PrintNode\Resources\PrintJob|RedirectResponse
    {
        $this->shipment = $shipment;
        $this->initialisationFromGroup($shipment->group, $request);

        $packingBenchId = Arr::get($this->validatedData, 'packing_bench');

        return $this->handle($shipment, $request->user(), packingBenchId: $packingBenchId === null ? null : (int) $packingBenchId);
    }

    public function getCommandSignature(): string
    {
        return 'printer:print-shipment-label {deliveryNote} {user}';
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asCommand(Command $command): void
    {
        $user         = User::where('slug', $command->argument('user'))->firstOrFail();
        $deliveryNote = DeliveryNote::where('slug', $command->argument('deliveryNote'))->firstOrFail();
        foreach ($deliveryNote->shipments as $shipment) {
            $this->handle($shipment, $user, $command);
        }
    }

}
