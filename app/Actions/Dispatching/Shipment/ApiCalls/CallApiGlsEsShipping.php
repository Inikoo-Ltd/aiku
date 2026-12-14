<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 15 Aug 2025 11:09:18 Central European Summer Time, Malaga, Spain
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment\ApiCalls;

use App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData;
use App\Actions\OrgAction;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Http\Resources\Dispatching\ShippingPalletReturnResource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipper;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class CallApiGlsEsShipping extends OrgAction
{
    use AsAction;
    use WithAttributes;

    public function getAccessToken(Shipper $shipper): string
    {
        if (app()->environment('production')) {
            return Arr::get($shipper->settings, 'guid');
        } else {
            return config('app.sandbox.shipper_gls_es_token');
        }
    }

    public function getBaseUrl(): string
    {
        return 'https://wsclientes.asmred.com';
    }


    public function handle(DeliveryNote|PalletReturn $parent, Shipper $shipper): array
    {
        if ($parent instanceof PalletReturn) {
            $parentResource = ShippingPalletReturnResource::make($parent)->getArray();
        } else {
            $parentResource = GetShippingDeliveryNoteData::run($parent);
        }

        $countryCode = Arr::get($parentResource, 'to_address.country_code');
        $limit = 31.5;
        $totalWeight = $parent->effective_weight / 1000;
        $totalParcel = count($parent->parcels ?? []);

        if ($this->requiresPerParcelShipments($countryCode, $totalParcel)) {
            return $this->splitByWeightLimit($parent, $shipper, $limit, $totalWeight);
        }

        $modelData = $this->createGlsEsShipment($parent, $shipper);
        if (Arr::has($modelData, 'error')) {
            return [
                'status'    => 'fail',
                'errorData' => [
                    'message' => Arr::get($modelData, 'error')
                ],
                'modelData' => []
            ];
        }

        $result = $this->getGlsEsLabel($shipper, $modelData);
        if ($result['status'] === 'success' && $totalParcel > 1) {
            $result['modelData'] = $this->withEveryParcelTrackId($result['modelData'], $totalParcel);
        }

        return $result;
    }

    /**
     * One Envio with several Bultos to Portugal gets a GLS Track ID per box, but the booking
     * response only gives the first (PRE-178): the others are printed on the label pages.
     *
     * @param  array<string, mixed>  $modelData
     * @return array<string, mixed>
     */
    public function withEveryParcelTrackId(array $modelData, int $numberParcels): array
    {
        $modelData['number_parcels'] = $numberParcels;

        $firstTrackId = (string)$modelData['tracking'];
        if (strlen($firstTrackId) !== 8) {
            return $modelData;
        }

        $trackIds = rescue(fn () => $this->getLabelTrackIds(base64_decode($modelData['label']), $firstTrackId), [], false);
        if (count($trackIds) === $numberParcels) {
            $modelData['tracking']               = implode(',', $trackIds);
            $modelData['trackings']              = $trackIds;
            $modelData['data']['one_expedition'] = true;
        }

        return $modelData;
    }

    /**
     * Each label page prints its Track ID right after the destination postcode, so the text
     * before the known first ID on page one finds the ID on every page. Any doubt returns none.
     *
     * @return array<int, string>
     */
    public function getLabelTrackIds(string $pdf, string $firstTrackId): array
    {
        $pages = (new \Smalot\PdfParser\Parser())->parseContent($pdf)->getPages();

        if (!$pages || !preg_match('/^(.*\S.*?)'.preg_quote($firstTrackId, '/').'(?![A-Za-z0-9])/m', $pages[0]->getText(), $line)) {
            return [];
        }

        $trackIds = [];
        foreach ($pages as $page) {
            if (!preg_match('/^'.preg_quote($line[1], '/').'([A-Z0-9]{8})(?![A-Za-z0-9])/m', $page->getText(), $match)) {
                return [];
            }
            $trackIds[] = $match[1];
        }

        if ($trackIds[0] !== $firstTrackId || count(array_unique($trackIds)) !== count($trackIds)) {
            return [];
        }

        return $trackIds;
    }

    /**
     * EuroBusinessParcel (service 74) rejects Envio with Bultos > 1: in 120 days of production
     * traffic not one light multi parcel international shipment got through the single Envio
     * path, while every one sent as one Envio per parcel succeeded. ES and PT (service 1)
     * accept multi parcel Envios, so they keep the single call.
     */
    public function requiresPerParcelShipments(?string $countryCode, int $totalParcel): bool
    {
        return !in_array($countryCode, ['ES', 'PT']) && $totalParcel > 1;
    }

    public function splitByWeightLimit(DeliveryNote|PalletReturn $parent, Shipper $shipper, float $limit, float $totalWeight)
    {
        $parcels = $parent->parcels ?? [];
        $parcelWeights = [];
        foreach ($parcels as $parcel) {
            $parcelWeights[] = (float)Arr::get($parcel, 'weight', 1.0);
        }
        if (empty($parcelWeights)) {
            $parcelWeights[] = $totalWeight;
        }

        $weightsToShip = [];
        foreach ($parcelWeights as $w) {
            if ($w > $limit) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'International shipping max weight per parcel is ' . $limit
                    ],
                    'modelData' => []
                ];
            } else {
                $weightsToShip[] = $w;
            }
        }

        $xmlPayloads = [];
        foreach ($weightsToShip as $index => $splitWeight) {
            $xmlPayloads[] = $this->getCreateLabelXml($parent, $shipper, $splitWeight, $index);
        }

        $headers = [
            "Content-Type: text/xml; charset=utf-8",
            "SOAPAction: \"http://www.asmred.com/GrabaServicios\""
        ];
        $url = $this->getBaseUrl() . "/b2b.asmx";
        $createResults = $this->executeParallelCurl($xmlPayloads, $url, $headers);

        $trackings = [];
        $barcodes = [];
        $expeditions = [];
        $soapResults = [];
        foreach ($createResults as $index => $res) {
            if (!$res['success'] || empty($res['content'])) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Split shipment failed (connection issue): ' . ($res['error'] ?? 'No response')
                    ],
                    'modelData' => []
                ];
            }

            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($res['content'], null, null, "http://schemas.xmlsoap.org/soap/envelope/");
            if ($xml === false) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Split shipment failed: Invalid XML response'
                    ],
                    'modelData' => []
                ];
            }

            $xml->registerXPathNamespace('asm', 'http://www.asmred.com/');
            $arr = $xml->xpath("//asm:GrabaServiciosResponse/asm:GrabaServiciosResult");
            if (empty($arr)) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Split shipment failed: GrabaServiciosResult not found'
                    ],
                    'modelData' => []
                ];
            }

            $ret = $arr[0]->xpath("//Servicios/Envio");
            if (empty($ret)) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Split shipment failed: Envio not found'
                    ],
                    'modelData' => []
                ];
            }

            $error = (string)$ret[0]->Errores->Error;
            if ($error) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Split shipment failed: ' . $error
                    ],
                    'modelData' => []
                ];
            }

            $codExp = $ret[0]->xpath("//Servicios/Envio/@codexp");
            $cb = $ret[0]->xpath("//Servicios/Envio/@codbarras");
            $uid = $ret[0]->xpath("//Servicios/Envio/@uid");

            $codbarras = (string)$cb[0]["codbarras"];
            $barcodes[] = $codbarras;
            $expeditions[] = (string)$codExp[0]["codexp"];
            $tracking = $this->getTrackingNumber($ret[0]);
            $trackings[] = $tracking;

            $soapResults[$index] = [
                'reference' => $codbarras,
                'trackings' => [$tracking],
                'tracking' => $tracking,
                'data' => [
                    'codexp' => (string)$codExp[0]["codexp"],
                    'codbarras' => $codbarras,
                    'uid' => (string)$uid[0]["uid"],
                ]
            ];
        }

        $uidClient = $this->getAccessToken($shipper);
        $labelXmlPayloads = [];
        foreach ($barcodes as $reference) {
            $labelXmlPayloads[] = '<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
<soap:Body>
   <EtiquetaEnvioV2 xmlns="http://www.asmred.com/">
      <uidcliente>' . $uidClient . '</uidcliente>
      <codigo>' . $reference . '</codigo>
      <tipoEtiqueta>PDF</tipoEtiqueta>
   </EtiquetaEnvioV2>
</soap:Body>
</soap:Envelope>';
        }

        $labelHeaders = [
            "Content-Type: text/xml; charset=utf-8",
            "SOAPAction: \"http://www.asmred.com/EtiquetaEnvioV2\""
        ];
        $labelResults = $this->executeParallelCurl($labelXmlPayloads, $url, $labelHeaders);

        $labels = [];
        $lastModelData = [];
        foreach ($labelResults as $index => $res) {
            if (!$res['success'] || empty($res['content'])) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Failed to retrieve label for split shipment (connection issue): ' . ($res['error'] ?? 'No response')
                    ],
                    'modelData' => []
                ];
            }

            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($res['content']);
            if ($xml === false) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Failed to retrieve label for split shipment: Invalid XML response'
                    ],
                    'modelData' => []
                ];
            }

            $xml->registerXPathNamespace('soap', 'http://schemas.xmlsoap.org/soap/envelope/');
            $xml->registerXPathNamespace('asm', 'http://www.asmred.com/');
            $result = $xml->xpath('//soap:Body/asm:EtiquetaEnvioV2Response/asm:EtiquetaEnvioV2Result/Etiquetas/Etiqueta');

            if ($result === false || empty($result)) {
                return [
                    'status'    => 'fail',
                    'errorData' => [
                        'message' => 'Failed to retrieve label for split shipment: No label found'
                    ],
                    'modelData' => []
                ];
            }

            $labelBase64 = (string)$result[0];
            $labels[] = base64_decode($labelBase64);

            $modelData = $soapResults[$index];
            $modelData['label'] = $labelBase64;
            $modelData['label_type'] = ShipmentLabelTypeEnum::PDF;
            $modelData['number_parcels'] = 1;
            $lastModelData = $modelData;
        }

        try {
            $mergedLabelBase64 = $this->mergePdfStrings($labels);
        } catch (\Throwable $e) {
            return [
                'status'    => 'fail',
                'errorData' => [
                    'message' => 'Failed to merge PDF labels: ' . $e->getMessage()
                ],
                'modelData' => []
            ];
        }

        $finalModelData = $lastModelData;
        $finalModelData['tracking'] = implode(',', $trackings);
        $finalModelData['trackings'] = $trackings;
        $finalModelData['label'] = $mergedLabelBase64;
        $finalModelData['number_parcels'] = count($trackings);
        $finalModelData['data']['codexps'] = $expeditions;

        return [
            'status'    => 'success',
            'modelData' => $finalModelData,
            'errorData' => []
        ];
    }

    public function getGlsEsLabel(Shipper $shipper, array $modelData): array
    {
        $errorData = [];

        $uidClient = $this->getAccessToken($shipper);
        $reference = $modelData['data']['codbarras'];
        $url       = $this->getBaseUrl() . "/b2b.asmx";

        $xml = '<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
<soap:Body>
   <EtiquetaEnvioV2 xmlns="http://www.asmred.com/">
      <uidcliente>' . $uidClient . '</uidcliente>
      <codigo>' . $reference . '</codigo>
      <tipoEtiqueta>PDF</tipoEtiqueta>
   </EtiquetaEnvioV2>
</soap:Body>
</soap:Envelope>';


        $ch = curl_init();

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: text/xml; charset=utf-8",
            "SOAPAction: \"http://www.asmred.com/EtiquetaEnvioV2\""
        ]);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $postResult = curl_exec($ch);

        if (curl_errno($ch)) {
            $errorData = [
                'message' => 'No se pudo llamar al WS de GLS: ' . curl_error($ch),
            ];
        }

        return $this->parseLabelResponse($postResult, $modelData, $errorData);
    }

    /**
     * @param  array<string, mixed>  $modelData
     * @param  array<string, string>  $errorData
     */
    protected function parseLabelResponse(string|bool $postResult, array $modelData, array $errorData = []): array
    {
        $status = 'fail';

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($postResult);

        $numberParcels = 0;

        if ($xml === false) {
            $errorData = [
                'message' => 'No se encontraron etiquetas',
            ];
        } else {
            $xml->registerXPathNamespace('soap', 'http://schemas.xmlsoap.org/soap/envelope/');
            $xml->registerXPathNamespace('asm', 'http://www.asmred.com/');

            $result = $xml->xpath('//soap:Body/asm:EtiquetaEnvioV2Response/asm:EtiquetaEnvioV2Result/Etiquetas/Etiqueta');

            if ($result === false) {
                $errorData = [
                    'message' => 'Error en la consulta XPath'
                ];
            } elseif (empty($result)) {
                $errorData = [
                    'message' => 'No se encontraron etiquetas'
                ];
            } else {
                $status        = 'success';
                $numberParcels = count($result);

                if ($numberParcels === 1) {
                    $modelData['label'] = (string)$result[0];
                } else {
                    try {
                        $modelData['label'] = $this->mergePdfStrings(
                            array_map(fn ($etiqueta) => base64_decode((string)$etiqueta), $result)
                        );
                    } catch (\Throwable $e) {
                        $status    = 'fail';
                        $errorData = [
                            'message' => 'Failed to merge parcel labels: '.$e->getMessage(),
                        ];
                    }
                }
            }
        }
        data_set($modelData, 'label_type', ShipmentLabelTypeEnum::PDF);
        data_set($modelData, 'number_parcels', $numberParcels);

        return [
            'status'    => $status,
            'modelData' => $modelData,
            'errorData' => $errorData,
        ];
    }

    public function createGlsEsShipment(DeliveryNote|PalletReturn $parent, Shipper $shipper, ?float $splitWeight = null): array
    {
        $modelData = [];

        $url = $this->getBaseUrl() . "/b2b.asmx";
        $ch  = curl_init();

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $this->getCreateLabelXml($parent, $shipper, $splitWeight));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: text/xml; charset=utf-8",
            "SOAPAction: \"http://www.asmred.com/GrabaServicios\""
        ]);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $postResult = curl_exec($ch);
        if (curl_errno($ch)) {
            $errorMsg = curl_error($ch);
            curl_close($ch);
            $modelData['error'] = 'No se pudo llamar al WS de GLS: ' . $errorMsg;

            return $modelData;
        }
        curl_close($ch);

        if ($postResult === false || $postResult === '') {
            $modelData['error'] = 'No response from GLS Spain API';

            return $modelData;
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($postResult, null, null, "http://schemas.xmlsoap.org/soap/envelope/");

        if ($xml === false) {
            $modelData['error'] = 'Invalid XML response from GLS Spain API';

            return $modelData;
        }

        $xml->registerXPathNamespace('asm', 'http://www.asmred.com/');
        $arr = $xml->xpath("//asm:GrabaServiciosResponse/asm:GrabaServiciosResult");

        if (empty($arr)) {
            $modelData['error'] = 'GrabaServiciosResult not found in response';

            return $modelData;
        }

        $ret = $arr[0]->xpath("//Servicios/Envio");

        if (empty($ret)) {
            $modelData['error'] = 'Envio not found in response';

            return $modelData;
        }

        $error = (string)$ret[0]->Errores->Error;


        if ($error) {
            $modelData['error'] = $error;

            return $modelData;
        }


        $codExp                      = $ret[0]->xpath("//Servicios/Envio/@codexp");
        $modelData['data']['codexp'] = (string)$codExp[0]["codexp"];

        $cb                             = $ret[0]->xpath("//Servicios/Envio/@codbarras");
        $modelData['data']['codbarras'] = (string)$cb[0]["codbarras"];

        $uid                      = $ret[0]->xpath("//Servicios/Envio/@uid");
        $modelData['data']['uid'] = (string)$uid[0]["uid"];


        $modelData['reference']   = $modelData['data']['codbarras'];
        $modelData['tracking']    = $this->getTrackingNumber($ret[0]);
        $modelData['trackings'][] = $modelData['tracking'];

        return $modelData;
    }

    /**
     * International services return the GLS Track ID (the "Z..." code printed on the label) as
     * Referencia tipo G; only that one works on GLS tracking outside Spain. Domestic shipments
     * have no tipo G, so they keep the Spanish barcode.
     */
    public function getTrackingNumber(\SimpleXMLElement $envio): string
    {
        $trackId = $envio->xpath('Referencias/Referencia[@tipo="G"]');

        return trim((string)($trackId[0] ?? '')) ?: (string)$envio['codbarras'];
    }

    /**
     * The company leads, otherwise the courier cannot find a business addressed only to a person;
     * GLS ES has a single name field, so the contact follows the company in it.
     */
    public function getRecipientName(array $parentResource): string
    {
        $company = trim((string)Arr::get($parentResource, 'to_company_name'));
        $contact = trim((string)Arr::get($parentResource, 'to_contact_name'));

        if ($company && $contact && strcasecmp($company, $contact) !== 0) {
            return Str::limit($company, 60 - mb_strwidth(' / '.Str::limit($contact, 25, '')), '').' / '.Str::limit($contact, 25, '');
        }

        return Str::limit($company ?: $contact ?: 'anonymous', 60, '');
    }

    /**
     * In the street and the city GLS Spain prints only ASCII, Á-Ú / á-ú (bar Ã) and º ª ¡ ¿: every
     * other letter vanishes, so "Mühlenstraße" came out as "Mhlenstrae" and "Štúrova" as "túrova"
     * (HELP-4555, checked letter by letter on the GLS sandbox). German letters are written the
     * German way, the floor sign ° as º, the rest lose their accent.
     */
    public function spellForGlsEs(?string $value): string
    {
        $value = trim((string)$value);

        return preg_replace_callback(
            '/[^\x00-\x7FÁÂÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚáâäåæçèéêëìíîïðñòóôõöøùúºª¡¿]/u',
            fn ($letter) => ['ü' => 'ue', 'Ü' => 'Ue', 'ß' => 'ss', 'ẞ' => 'SS', '°' => 'º'][$letter[0]] ?? Str::ascii($letter[0]),
            \Normalizer::normalize($value) ?: $value
        ) ?? $value;
    }

    public function getCreateLabelXml(DeliveryNote|PalletReturn $parent, Shipper $shipper, ?float $splitWeight = null, ?int $suffix = null): string
    {
        $uidClient = $this->getAccessToken($shipper);

        if ($parent instanceof PalletReturn) {
            $parentResource = ShippingPalletReturnResource::make($parent)->getArray();
        } else {
            $parentResource = GetShippingDeliveryNoteData::run($parent);
        }
        $parcels = $parent->parcels;


        $fromContactName = Str::limit(Arr::get($parentResource, 'from_company_name'), 60);
        if (!$fromContactName) {
            $fromContactName = Str::limit(Arr::get($parentResource, 'from_contact_name'), 60);
        }
        if (!$fromContactName) {
            $fromContactName = 'Seller';
        }

        $contactName = $this->getRecipientName($parentResource);

        $shippingNotes = $parent->shipping_notes ?? '';
        $shippingNotes = Str::limit(preg_replace("/[^A-Za-z0-9 \-]/", '', strip_tags($shippingNotes)), 60, '');

        $weight = $splitWeight ?? ($parent->effective_weight / 1000);

        $countryCode = Arr::get($parentResource, 'to_address.country_code');
        if (in_array($countryCode, ['ES', 'PT'])) {
            $service = '1';
        } else {
            $service = '74';
        }

        $shipmentData                      = array();
        $shipmentData["date"]              = Carbon::now()->format('d/m/Y');
        $shipmentData["service"]           = $service;
        $shipmentData["time"]              = "18";
        $shipmentData["parcels"]           = $splitWeight ? 1 : count($parcels);
        $shipmentData["weight"]            = $weight;
        $shipmentData["reem"]              = "0";
        $shipmentData["from_name"]         = $fromContactName;
        $shipmentData["from_address"]      = trim(Arr::get($parentResource, 'from_address.address_line_1') . ' ' . Arr::get($parentResource, 'from_address.address_line_2'));
        $shipmentData["from_city"]         = Arr::get($parentResource, 'from_address.locality');
        $shipmentData["from_country_code"] = Arr::get($parentResource, 'from_address.country_code');
        $shipmentData["from_postal_code"]  = Arr::get($parentResource, 'from_address.postal_code');

        $shipmentData["to_name"]         = $contactName;
        $shipmentData["to_address"]      = $this->spellForGlsEs(Arr::get($parentResource, 'to_address.address_line_1') . ' ' . Arr::get($parentResource, 'to_address.address_line_2'));
        $shipmentData["to_city"]         = $this->spellForGlsEs(Arr::get($parentResource, 'to_address.locality'));
        $shipmentData["to_country_code"] = Arr::get($parentResource, 'to_address.country_code');
        $shipmentData["to_postal_code"]  = Arr::get($parentResource, 'to_address.postal_code');
        $shipmentData["to_phone"]        = Arr::get($parentResource, 'to_phone');
        $shipmentData["to_email"]        = Arr::get($parentResource, 'to_email');
        $shipmentData["notes"]           = $shippingNotes;
        $shipmentData["nif"]             = "";
        $shipmentData["portage"]         = "P";

        if (app()->environment('local')) {
            $shipmentData["RefC"] = 'test+' . rand(1000, 9999) . ' ' . strtoupper($parent->reference) . ' V2';
        } else {
            $shipmentData["RefC"] = $this->buildRefC($parent->reference, $suffix);
        }


        if (Arr::get($parentResource, 'cash_on_delivery') && ($suffix === null || $suffix === 0)) {
            $amount               = Arr::get($parentResource, 'cash_on_delivery.amount');
            $amount               = str_replace('.', ',', (string)$amount);
            $shipmentData["reem"] = $amount;
        }

        $shipmentData = $this->xmlEscape($shipmentData);

        return '<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
<soap:Body>
<GrabaServicios xmlns="http://www.asmred.com/">
<docIn>
   <Servicios uidcliente="' . $uidClient . '" xmlns="http://www.asmred.com/">
      <Envio>
         <Fecha>' . $shipmentData["date"] . '</Fecha>
         <Servicio>' . $shipmentData["service"] . '</Servicio>
         <Horario>' . $shipmentData["time"] . '</Horario>
         <Bultos>' . $shipmentData["parcels"] . '</Bultos>
         <Peso>' . $shipmentData["weight"] . '</Peso>
         <Portes>' . $shipmentData["portage"] . '</Portes>
         <Importes>
            <Reembolso>' . $shipmentData["reem"] . '</Reembolso>
         </Importes>
         <Remite>
            <Nombre>' . $shipmentData["from_name"] . '</Nombre>
            <Direccion>' . $shipmentData["from_address"] . '</Direccion>
            <Poblacion>' . $shipmentData["from_city"] . '</Poblacion>
            <Pais>' . $shipmentData["from_country_code"] . '</Pais>
            <CP>' . $shipmentData["from_postal_code"] . '</CP>
         </Remite>
         <Destinatario>
            <Nombre>' . $shipmentData["to_name"] . '</Nombre>
            <Direccion>' . $shipmentData["to_address"] . '</Direccion>
            <Poblacion>' . $shipmentData["to_city"] . '</Poblacion>
            <Pais>' . $shipmentData["to_country_code"] . '</Pais>
            <CP>' . $shipmentData["to_postal_code"] . '</CP>
            <Telefono>' . $shipmentData["to_phone"] . '</Telefono>
            <Email>' . $shipmentData["to_email"] . '</Email>
            <NIF>' . $shipmentData["nif"] . '</NIF>
            <Observaciones>' . $shipmentData["notes"] . '</Observaciones>
         </Destinatario>
         <Referencias>
            <Referencia tipo="C">' . $shipmentData["RefC"] . '</Referencia>
         </Referencias>
      </Envio>
   </Servicios>
</docIn>
</GrabaServicios>
</soap:Body>
</soap:Envelope>';
    }

    /**
     * RefC (Referencia tipo C) allows at most 15 characters and must stay unique per
     * shipment, so when it runs over the decorative " V2" marker goes first and only then
     * the reference itself is trimmed; the "-b-N" parcel suffix is never cut, otherwise the
     * parcels of one split order would collide on the same reference.
     */
    public function buildRefC(string $reference, ?int $suffix): string
    {
        $tail = $suffix !== null ? '-b-' . ($suffix + 1) : '';
        $refC = strtoupper($reference) . ' V2';

        if (strlen($refC . $tail) > 15) {
            $refC = strtoupper($reference);
        }
        if (strlen($refC . $tail) > 15) {
            $refC = substr($refC, 0, 15 - strlen($tail));
        }

        return $refC . $tail;
    }

    /**
     * Customer supplied values go straight into hand built SOAP XML, so a name like
     * "Boulangerie & Fils" used to produce an invalid document and a failed shipment.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    protected function xmlEscape(array $values): array
    {
        return array_map(
            fn ($value) => htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            $values
        );
    }

    private function mergePdfStrings(array $pdfStrings): string
    {
        $mpdf = new \Mpdf\Mpdf();
        foreach ($pdfStrings as $pdfString) {
            $tempFile = tempnam(sys_get_temp_dir(), 'pdf_merge_');
            file_put_contents($tempFile, $pdfString);
            try {
                $pageCount = $mpdf->setSourceFile($tempFile);
                for ($i = 1; $i <= $pageCount; $i++) {
                    $tplId = $mpdf->importPage($i);
                    $size = $mpdf->getTemplateSize($tplId);
                    $orientation = ($size['height'] > $size['width']) ? 'P' : 'L';
                    $mpdf->AddPageByArray([
                        'orientation' => $orientation,
                        'newformat' => [$size['width'], $size['height']],
                        'mgl' => 0,
                        'mgr' => 0,
                        'mgt' => 0,
                        'mgb' => 0,
                    ]);
                    $mpdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
                }
            } finally {
                @unlink($tempFile);
            }
        }
        return base64_encode($mpdf->Output('', 'S'));
    }

    public function executeParallelCurl(array $xmlPayloads, string $url, array $headers): array
    {
        $mh = curl_multi_init();
        $handles = [];
        $results = [];

        foreach ($xmlPayloads as $key => $xml) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HEADER, false);
            curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
            curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);

            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        $active = null;
        do {
            $mrc = curl_multi_exec($mh, $active);
        } while ($mrc == CURLM_CALL_MULTI_PERFORM);

        while ($active && $mrc == CURLM_OK) {
            if (curl_multi_select($mh) != -1) {
                do {
                    $mrc = curl_multi_exec($mh, $active);
                } while ($mrc == CURLM_CALL_MULTI_PERFORM);
            } else {
                usleep(100);
                do {
                    $mrc = curl_multi_exec($mh, $active);
                } while ($mrc == CURLM_CALL_MULTI_PERFORM);
            }
        }

        foreach ($handles as $key => $ch) {
            $error = curl_error($ch);
            $content = curl_multi_getcontent($ch);
            if ($error) {
                $results[$key] = [
                    'success' => false,
                    'error' => $error,
                    'content' => null,
                ];
            } else {
                $results[$key] = [
                    'success' => true,
                    'error' => null,
                    'content' => $content,
                ];
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);

        return $results;
    }
}
