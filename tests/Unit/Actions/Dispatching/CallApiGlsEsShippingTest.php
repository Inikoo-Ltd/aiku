<?php

use App\Actions\Dispatching\Shipment\ApiCalls\CallApiGlsEsShipping;

it('splits every international multi parcel shipment regardless of weight', function (?string $country, int $parcels, bool $expected) {
    expect((new CallApiGlsEsShipping())->requiresPerParcelShipments($country, $parcels))->toBe($expected);
})->with([
    'FR 2 light parcels'  => ['FR', 2, true],
    'DE 3 parcels'        => ['DE', 3, true],
    'FR single parcel'    => ['FR', 1, false],
    'ES multi parcel'     => ['ES', 3, false],
    'PT multi parcel'     => ['PT', 2, false],
    'missing country'     => [null, 2, true],
]);

function glsEsLabelResponse(array $base64Labels): string
{
    $etiquetas = implode('', array_map(fn ($label) => '<Etiqueta tipo="PDF">'.$label.'</Etiqueta>', $base64Labels));

    return '<?xml version="1.0" encoding="utf-8"?>'
        .'<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
        .'<soap:Body><EtiquetaEnvioV2Response xmlns="http://www.asmred.com/"><EtiquetaEnvioV2Result>'
        .'<Etiquetas xmlns="">'.$etiquetas.'</Etiquetas>'
        .'</EtiquetaEnvioV2Result></EtiquetaEnvioV2Response></soap:Body></soap:Envelope>';
}

function parseGlsEsLabelResponse(string $response): array
{
    $reflection = new ReflectionMethod(CallApiGlsEsShipping::class, 'parseLabelResponse');
    $reflection->setAccessible(true);

    return $reflection->invoke(new CallApiGlsEsShipping(), $response, ['data' => ['codbarras' => 'X']]);
}

function tinyPdfBase64(string $text): string
{
    $pdf = new \Mpdf\Mpdf();
    $pdf->WriteHTML('<h1>'.$text.'</h1>');

    return base64_encode($pdf->Output('', 'S'));
}

it('merges every returned label instead of keeping only the last one', function () {
    $result = parseGlsEsLabelResponse(glsEsLabelResponse([tinyPdfBase64('Parcel 1'), tinyPdfBase64('Parcel 2'), tinyPdfBase64('Parcel 3')]));

    expect($result['status'])->toBe('success')
        ->and($result['modelData']['number_parcels'])->toBe(3);

    $tempFile = tempnam(sys_get_temp_dir(), 'gls_labels_');
    file_put_contents($tempFile, base64_decode($result['modelData']['label']));

    try {
        $inspector = new \Mpdf\Mpdf();
        expect($inspector->setSourceFile($tempFile))->toBe(3);
    } finally {
        @unlink($tempFile);
    }
});

it('stores a single returned label untouched', function () {
    $label  = tinyPdfBase64('Only parcel');
    $result = parseGlsEsLabelResponse(glsEsLabelResponse([$label]));

    expect($result['status'])->toBe('success')
        ->and($result['modelData']['number_parcels'])->toBe(1)
        ->and($result['modelData']['label'])->toBe($label);
});

it('fails cleanly when the response holds no labels', function () {
    $result = parseGlsEsLabelResponse(glsEsLabelResponse([]));

    expect($result['status'])->toBe('fail')
        ->and($result['errorData']['message'])->toBe('No se encontraron etiquetas');
});

it('keeps RefC within 15 characters without ever cutting the parcel suffix', function (string $reference, ?int $suffix, string $expected) {
    expect((new CallApiGlsEsShipping())->buildRefC($reference, $suffix))->toBe($expected);
})->with([
    'short ref, no suffix'          => ['AWS38309', null, 'AWS38309 V2'],
    'short ref, parcel 8'           => ['AWS38309', 7, 'AWS38309 V2-b-8'],
    'short ref, parcel 10 drops V2' => ['AWS38309', 9, 'AWS38309-b-10'],
    'long ref trims base not tail'  => ['REFERENCE12345', 9, 'REFERENCE1-b-10'],
    'long ref, no suffix'           => ['REFERENCE12345678', null, 'REFERENCE123456'],
]);

it('escapes customer data so the SOAP body stays valid XML', function () {
    $action     = new CallApiGlsEsShipping();
    $reflection = new ReflectionMethod(CallApiGlsEsShipping::class, 'xmlEscape');
    $reflection->setAccessible(true);

    $escaped = $reflection->invoke($action, [
        'to_name'    => 'Boulangerie & Fils <SARL>',
        'to_address' => "12 Rue de l'Église",
        'to_city'    => 'Besançon',
        'weight'     => 8.5,
    ]);

    $xml = simplexml_load_string('<Envio><Nombre>'.$escaped['to_name'].'</Nombre><Direccion>'.$escaped['to_address'].'</Direccion><Poblacion>'.$escaped['to_city'].'</Poblacion><Peso>'.$escaped['weight'].'</Peso></Envio>');

    expect($xml)->not->toBeFalse()
        ->and((string)$xml->Nombre)->toBe('Boulangerie & Fils <SARL>')
        ->and((string)$xml->Direccion)->toBe("12 Rue de l'Église")
        ->and((string)$xml->Poblacion)->toBe('Besançon')
        ->and((string)$xml->Peso)->toBe('8.5');
});

it('merges PDF strings preserving orientation and template size', function () {
    $pdf1 = new \Mpdf\Mpdf();
    $pdf1->WriteHTML('<h1>Page 1</h1>');
    $pdfString1 = $pdf1->Output('', 'S');

    $pdf2 = new \Mpdf\Mpdf();
    $pdf2->WriteHTML('<h1>Page 2</h1>');
    $pdfString2 = $pdf2->Output('', 'S');

    $action = new CallApiGlsEsShipping();
    $reflection = new ReflectionClass(CallApiGlsEsShipping::class);
    $method = $reflection->getMethod('mergePdfStrings');
    $method->setAccessible(true);

    $mergedBase64 = $method->invoke($action, [$pdfString1, $pdfString2]);
    $mergedPdf = base64_decode($mergedBase64);

    $tempFile = tempnam(sys_get_temp_dir(), 'test_merge_verify_');
    file_put_contents($tempFile, $mergedPdf);

    try {
        $inspector = new \Mpdf\Mpdf();
        $pageCount = $inspector->setSourceFile($tempFile);

        expect($pageCount)->toBe(2);

        $tplId1 = $inspector->importPage(1);
        $size1 = $inspector->getTemplateSize($tplId1);
        expect($size1['width'])->toBeGreaterThan(0);
        expect($size1['height'])->toBeGreaterThan(0);

        $tplId2 = $inspector->importPage(2);
        $size2 = $inspector->getTemplateSize($tplId2);
        expect($size2['width'])->toBeGreaterThan(0);
        expect($size2['height'])->toBeGreaterThan(0);
    } finally {
        @unlink($tempFile);
    }
});

it('uses the GLS Track ID when GLS returns one, otherwise the Spanish barcode', function (string $references, string $expected) {
    $envio = simplexml_load_string('<Envio codbarras="61771311823020"><Referencias>'.$references.'</Referencias></Envio>');

    expect((new CallApiGlsEsShipping())->getTrackingNumber($envio))->toBe($expected);
})->with([
    'international' => ['<Referencia tipo="C">AFR1</Referencia><Referencia tipo="G">Z6SYWVRR</Referencia><Referencia tipo="N">36448223959</Referencia>', 'Z6SYWVRR'],
    'domestic'      => ['<Referencia tipo="C">AFR1</Referencia>', '61771311823020'],
    'blank track id' => ['<Referencia tipo="G"> </Referencia>', '61771311823020'],
]);

it('addresses the label to the company before the contact', function (array $parentResource, string $expected) {
    expect((new CallApiGlsEsShipping())->getRecipientName($parentResource))->toBe($expected);
})->with([
    'company and contact'   => [['to_company_name' => 'AMLA Yoga, Meditation & Spirituality', 'to_contact_name' => 'Anja.Lange'], 'AMLA Yoga, Meditation & Spirituality / Anja.Lange'],
    'long company trimmed'  => [['to_company_name' => str_repeat('A', 70), 'to_contact_name' => 'Anja.Lange'], str_repeat('A', 47).' / Anja.Lange'],
    'accented contact'      => [['to_company_name' => str_repeat('A', 45), 'to_contact_name' => 'Ľubomír Šťastný'], str_repeat('A', 42).' / Ľubomír Šťastný'],
    'company is contact'    => [['to_company_name' => 'Anja Lange', 'to_contact_name' => 'anja lange'], 'Anja Lange'],
    'blank company'         => [['to_company_name' => '  ', 'to_contact_name' => 'Anja.Lange'], 'Anja.Lange'],
    'contact only'          => [['to_company_name' => '', 'to_contact_name' => 'Anja.Lange'], 'Anja.Lange'],
    'neither'               => [['to_company_name' => null, 'to_contact_name' => ''], 'anonymous'],
]);

it('writes the letters GLS Spain drops from street and city the German way', function (?string $value, string $expected) {
    expect((new CallApiGlsEsShipping())->spellForGlsEs($value))->toBe($expected);
})->with([
    'ü in street'            => ['Hülläcker, 1', 'Huelläcker, 1'],
    'ß and ü'                => ['Mühlenstraße 33 ', 'Muehlenstrasse 33'],
    'capital Ü'              => ['Überweg 2', 'Ueberweg 2'],
    'city'                   => ['Gießen', 'Giessen'],
    'letters GLS prints'     => ['Ölweg Göthe Äpfel ñé Ç ø', 'Ölweg Göthe Äpfel ñé Ç ø'],
    'slovak'                 => ['Štúrova 12, Žilina', 'Stúrova 12, Zilina'],
    'czech and polish'       => ['Řečkovice, Łódź Świętokrzyska', 'Reckovice, Lódz Swietokrzyska'],
    'hungarian and turkish'  => ['Kőszeg Űrhajós, Ağrı Şişli', 'Koszeg Urhajós, Agri Sisli'],
    'Ã, À, û and quotes'     => ["São Tomé, Àvila, Bûche, O’Brien", "Sao Tomé, Avila, Buche, O'Brien"],
    'spanish floor signs'    => ['C/ Mayor 3º 2ª, Piso 2°', 'C/ Mayor 3º 2ª, Piso 2º'],
    'decomposed ü'           => ["Mu\u{0308}hle", 'Muehle'],
    'missing'                => [null, ''],
]);

function glsEsLabelPagesBase64(array $pages): string
{
    $pdf = new \Mpdf\Mpdf();
    foreach ($pages as $index => $lines) {
        if ($index > 0) {
            $pdf->AddPage();
        }
        $pdf->WriteHTML(implode('', array_map(fn ($line) => '<p>'.$line.'</p>', $lines)));
    }

    return base64_encode($pdf->Output('', 'S'));
}

it('stores the GLS Track ID of every box of a multi parcel Portugal shipment', function () {
    $label = glsEsLabelPagesBase64([
        ['MEA0 PT Q76', '6100-741Z7A3DQYT', 'ES370003 13:56:3320.11.2026 001002'],
        ['MEA0 PT Q76', '6100-741Z7A3DQYU', 'ES370003 13:56:3320.11.2026 002002'],
    ]);

    $modelData = (new CallApiGlsEsShipping())->withEveryParcelTrackId(['label' => $label, 'tracking' => 'Z7A3DQYT', 'trackings' => ['Z7A3DQYT'], 'number_parcels' => 1], 2);

    expect($modelData['tracking'])->toBe('Z7A3DQYT,Z7A3DQYU')
        ->and($modelData['trackings'])->toBe(['Z7A3DQYT', 'Z7A3DQYU'])
        ->and($modelData['number_parcels'])->toBe(2)
        ->and($modelData['data']['one_expedition'])->toBeTrue();
});

it('keeps the booked tracking when the label does not give a Track ID for every box', function () {
    $broken = (new CallApiGlsEsShipping())->withEveryParcelTrackId(['label' => base64_encode('not a pdf'), 'tracking' => 'Z7A3DQYT', 'trackings' => ['Z7A3DQYT']], 2);
    expect($broken['trackings'])->toBe(['Z7A3DQYT']);

    $label = glsEsLabelPagesBase64([['28001 61292321879453', 'Madrid'], ['28001 61292321879453', 'Madrid']]);

    $modelData = (new CallApiGlsEsShipping())->withEveryParcelTrackId(['label' => $label, 'tracking' => '61292321879453', 'trackings' => ['61292321879453'], 'number_parcels' => 1], 2);

    expect($modelData['tracking'])->toBe('61292321879453')
        ->and($modelData['trackings'])->toBe(['61292321879453'])
        ->and($modelData['number_parcels'])->toBe(2)
        ->and($modelData)->not->toHaveKey('data');
});
