<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Thu, 16 Jul 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Inventory\OrgStock\UI;

use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Models\Inventory\OrgStock;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Picqer\Barcode\BarcodeGenerator;
use Picqer\Barcode\BarcodeGeneratorPNG;
use Throwable;
use Symfony\Component\HttpFoundation\Response;

class PdfOrgStockLabel
{
    use AsAction;
    use Localizable;
    use WithInventoryAuthorisation {
        authorize as authorizeInventory;
    }

    private Organisation $organisation;
    private bool $canEdit = false;

    /**
     * The label stocks Aurora offered, kept to the millimetre so a roll bought for the old system
     * still prints straight out of this one. 105 x 37 is the exception: it is cut by hand from plain
     * A5 by those who found the 125 x 37 label too wide. 150 x 100 is the thermal roll a carton
     * label is printed on one at a time, so it has no sheet. 99 x 70 is an upright A4 cut into nine
     * with no margins, each label lying on its side, for an SKO label between the small stocks and
     * 130 x 60.
     */
    public const SIZES = [
        '63x29.6'   => ['width' => 63.0, 'height' => 29.6],
        '63.5x29.6' => ['width' => 63.5, 'height' => 29.6],
        '70x29.7'   => ['width' => 70.0, 'height' => 29.7],
        '70x30'     => ['width' => 70.0, 'height' => 30.0],
        '125x37'    => ['width' => 125.0, 'height' => 37.0],
        '105x37'    => ['width' => 105.0, 'height' => 37.0],
        '130x60'    => ['width' => 130.0, 'height' => 60.0],
        '99x70'     => ['width' => 99.0, 'height' => 70.0],
        '140x90'    => ['width' => 140.0, 'height' => 90.0],
        '97x69'     => ['width' => 97.0, 'height' => 69.0],
        '105x74.25' => ['width' => 105.0, 'height' => 74.25],
        '150x100'   => ['width' => 150.0, 'height' => 100.0],
    ];

    /**
     * The outer packing label carries far less than the unit one, so Aurora only ever offered it on
     * the stocks that suit a box, and those are the only ones offered here, with the 150 x 100 roll.
     */
    public const LEVEL_SIZES = [
        'unit' => ['63x29.6', '63.5x29.6', '70x29.7', '70x30', '125x37', '105x37', '130x60', '140x90'],
        'sko'    => ['63x29.6', '63.5x29.6', '70x29.7', '99x70', '130x60'],
        'carton' => ['97x69', '105x74.25', '150x100'],
    ];

    public const DEFAULT_SIZE = '63x29.6';

    /**
     * Only the unit label names the goods to whoever ends up holding them, so only it carries the
     * origin, the manufacturer and the weight. The SKO label is a box label, which can carry the account
     * signature when it is asked for.
     */
    public const LEVEL_FIELDS = [
        'unit' => ['with_image', 'with_made_in', 'with_manufactured_by', 'with_weight', 'with_custom_text', 'with_account_signature', 'with_eu_responsible_person', 'with_es_importer'],
        'sko'    => ['with_image', 'with_custom_text', 'with_account_signature'],
        'carton' => ['with_image', 'with_ingredients', 'with_custom_text'],
    ];

    /**
     * The A4 sheet each label size is die cut on, copied from Aurora's labels data so a box of sheets
     * bought for the old system prints straight out of this one. Each size has exactly one sheet, so
     * picking the size is what picks the sheet. EU30161 keeps the 2.5mm column gap and centred
     * margins it was first measured with here.
     */
    public const SHEETS = [
        '63x29.6'   => [
            'code'        => 'EU30161',
            'columns'     => 3,
            'rows'        => 9,
            'cell_width'  => 63.5,
            'cell_height' => 29.6,
            'margin_top'  => 15.3,
            'margin_left' => 7.25,
            'column_gap'  => 2.5,
            'row_gap'     => 0.0,
            'orientation' => 'P',
        ],
        '63.5x29.6' => [
            'code'        => 'SK06302900',
            'columns'     => 3,
            'rows'        => 9,
            'cell_width'  => 63.5,
            'cell_height' => 29.6,
            'margin_top'  => 15.3,
            'margin_left' => 9.75,
            'column_gap'  => 0.0,
            'row_gap'     => 0.0,
            'orientation' => 'P',
        ],
        '70x29.7'   => [
            'code'        => 'EU30040',
            'columns'     => 3,
            'rows'        => 10,
            'cell_width'  => 70.0,
            'cell_height' => 29.7,
            'margin_top'  => 0.0,
            'margin_left' => 0.0,
            'column_gap'  => 0.0,
            'row_gap'     => 0.0,
            'orientation' => 'P',
        ],
        '70x30'     => [
            'code'        => 'ES0027D',
            'columns'     => 3,
            'rows'        => 9,
            'cell_width'  => 70.0,
            'cell_height' => 30.0,
            'margin_top'  => 13.5,
            'margin_left' => 0.0,
            'column_gap'  => 0.0,
            'row_gap'     => 0.0,
            'orientation' => 'P',
        ],
        '125x37'    => [
            'code'        => 'EU30140',
            'columns'     => 1,
            'rows'        => 7,
            'cell_width'  => 125.0,
            'cell_height' => 37.0,
            'margin_top'  => 10.0,
            'margin_left' => 42.5,
            'column_gap'  => 0.0,
            'row_gap'     => 3.0,
            'orientation' => 'P',
        ],
        '105x37'    => [
            'code'        => 'A5-105x37',
            'paper'       => 'A5',
            'columns'     => 1,
            'rows'        => 5,
            'cell_width'  => 105.0,
            'cell_height' => 37.0,
            'margin_top'  => 6.5,
            'margin_left' => 21.5,
            'column_gap'  => 0.0,
            'row_gap'     => 3.0,
            'orientation' => 'P',
        ],
        '130x60'    => [
            'code'        => 'EU30137',
            'columns'     => 2,
            'rows'        => 3,
            'cell_width'  => 130.0,
            'cell_height' => 60.0,
            'margin_top'  => 10.0,
            'margin_left' => 16.0,
            'column_gap'  => 5.0,
            'row_gap'     => 5.0,
            'orientation' => 'L',
        ],
        '99x70'     => [
            'code'        => 'A4-99x70',
            'columns'     => 3,
            'rows'        => 3,
            'cell_width'  => 99.0,
            'cell_height' => 70.0,
            'margin_top'  => 0.0,
            'margin_left' => 0.0,
            'column_gap'  => 0.0,
            'row_gap'     => 0.0,
            'orientation' => 'P',
            'rotated'     => true,
        ],
        '140x90'    => [
            'code'        => 'EU30129',
            'columns'     => 1,
            'rows'        => 3,
            'cell_width'  => 140.0,
            'cell_height' => 90.0,
            'margin_top'  => 11.5,
            'margin_left' => 35.0,
            'column_gap'  => 0.0,
            'row_gap'     => 2.0,
            'orientation' => 'P',
        ],
        '97x69'     => [
            'code'        => 'EU30090',
            'columns'     => 2,
            'rows'        => 4,
            'cell_width'  => 97.0,
            'cell_height' => 69.0,
            'margin_top'  => 6.0,
            'margin_left' => 6.5,
            'column_gap'  => 3.0,
            'row_gap'     => 3.0,
            'orientation' => 'P',
        ],
        '105x74.25' => [
            'code'        => 'EU30036',
            'columns'     => 2,
            'rows'        => 4,
            'cell_width'  => 105.0,
            'cell_height' => 74.25,
            'margin_top'  => 0.0,
            'margin_left' => 0.0,
            'column_gap'  => 0.0,
            'row_gap'     => 0.0,
            'orientation' => 'P',
        ],
    ];

    private const CELL_PADDING = 1.5;

    /**
     * The top is trimmed closer than the other three sides. A label is read from its code down, so
     * the code wants to sit against the top edge, and the glyph's own ascent already contributes
     * about a millimetre of apparent space above it before any margin is added.
     */
    private const TOP_PADDING = 0.8;

    private const SHEET_ROW_SPACING = 3.0;

    /**
     * A printer feeds an A4 sheet a millimetre or two off its die cuts, so a label on a sheet keeps
     * its text and the rule under its code 2.5 mm in from either side, as Aurora's did, rather than
     * running them to the die cut where any offset pushes them onto the next label (HELP-4435).
     */
    private const SHEET_SIDE_PADDING = 2.5;

    private const WIDE_RATIO = 2.75;

    /**
     * The small unit stocks Aurora sold (63 x 29.6 up to 70 x 30) are laid out as Aurora printed
     * them: the code and name across the full width, and under the rule the wording down the left
     * half and the barcode over the right half.
     */
    private const SMALL_UNIT_MAX_HEIGHT = 30.0;

    private const SMALL_UNIT_MARGIN_LEFT = 1.2;

    private const SMALL_UNIT_MARGIN_RIGHT = 0.6;

    private const SMALL_UNIT_BARCODE_CLEARANCE = 0.6;

    private const POINT_MM = 0.3528;

    private const SKO_BARCODE_CLEARANCE = 1.0;

    private const SKO_MIN_TEXT_SIZE = 2.0;

    private const SKO_CHARACTER_WIDTH = 0.58;

    private const SKO_LINE_HEIGHT = 1.3;

    private const CODE128_MODULE_MM = 0.3804;

    private const CODE128_HEIGHT_MM = 10.05;

    private const EAN13_WIDTH_MM = 36.94;

    private const EAN13_HEIGHT_MM = 25.48;

    /**
     * What is kept clear under the unit barcode once it is grown into the room the header leaves, so
     * a header that wraps a little later than estimated pushes the barcode against the bottom edge
     * instead of onto a second page.
     */
    private const UNIT_BARCODE_CLEARANCE = 1.5;

    /**
     * A hand-held scanner stops reading an EAN-13 whose narrowest bar is under 0.264 mm, the GS1
     * floor of 80 % magnification. Aurora's half-size barcode on the long, low stocks sat at
     * 0.165 mm, so it is printed at its full 100 % here and the picture gives way to make room for it.
     */
    private const WIDE_BARCODE_SIZE = 1.0;

    /**
     * @throws \Mpdf\MpdfException
     */
    public function handle(OrgStock $orgStock, string $level, array $options): Response
    {
        $level = isset(self::LEVEL_FIELDS[$level]) ? $level : 'unit';

        if (($options['standard'] ?? 'localised') === 'unified') {
            return PdfOrgStockUnifiedLabel::run($orgStock, $level, $this->getSupplierProduct($orgStock, $options), $options['batch'] ?? null);
        }

        $commercialisingOrganisation = GetOrgStockLabelData::make()->getCommercialisingOrganisation($orgStock, (int) ($options['commercialised_by'] ?? 0) ?: null);
        $labelOrganisation           = $commercialisingOrganisation ?? $orgStock->organisation;

        return $this->withLocale(
            $labelOrganisation->language?->code,
            fn () => $this->getLocalisedLabelResponse($orgStock, $level, $options, $commercialisingOrganisation)
        );
    }

    /**
     * The label speaks the language of the organisation it is printed for, as Aurora printed it per
     * account, so an ES label reads "Importado de" whoever happens to be signed in when it is printed.
     *
     * @throws \Mpdf\MpdfException
     */
    private function getLocalisedLabelResponse(OrgStock $orgStock, string $level, array $options, ?Organisation $commercialisingOrganisation): Response
    {
        $label = GetOrgStockLabelData::run(
            $orgStock,
            $level,
            $this->getSupplierProduct($orgStock, $options),
            $commercialisingOrganisation
        );

        /* The unit label is built around its barcode, so without one there is nothing to print. The
           SKO label never carries one, and prints for a box that has not been given a number yet. */
        if ($level === 'unit' && blank($label['barcode']['number'])) {
            abort(404, __('This org stock has no barcode yet'));
        }

        $show     = $this->getVisibleFields($options, $label, $level);

        if ($show['signature']) {
            $label['made_in'] = $label['made_in_without_organisation'];
        }
        $sizeKey  = $this->getSizeKey($options, $level);
        $isSheet  = ($options['layout'] ?? 'single') === 'sheet' && isset(self::SHEETS[$sizeKey]);
        $size     = self::SIZES[$sizeKey];
        $filename = 'label-'.$orgStock->code.'-'.$level.($isSheet ? '-'.self::SHEETS[$sizeKey]['code'] : '').'.pdf';

        $withBarcode = filled($label['barcode']['number']);

        $pdf = $isSheet
            ? $this->getSheetPdf(self::SHEETS[$sizeKey], $label, $show, $options, $level, $withBarcode, $filename)
            : $this->getSingleLabelPdf($label, $show, $options, $size, $level, $withBarcode, $filename);

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$filename.'"');
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    private function getSingleLabelPdf(array $label, array $show, array $options, array $size, string $level, bool $withBarcode, string $filename)
    {
        $scale = $this->getScale($size['width'], $size['height'], $level, $show['image'], $withBarcode, $label, $show['weight'], $this->getExtraTexts($show, $label, $options));

        return PDF::loadView('labels.templates.pdf.org_stock.label', [
            'label'      => $label,
            'show'       => $show,
            'level'      => $level,
            'skoBarcode' => $this->getSkoBarcode($label, $level, $size['width'], $size['height']),
            'cartonBarcode' => $this->getCartonBarcode($label, $level, $size['width'], $size['height']),
            'customText' => $this->getCustomText($options),
            'scale'      => $scale,
        ], [], [
            'title'         => $filename,
            'format'        => [$size['width'], $size['height']],
            'margin_left'   => $scale['margin_left'] ?? self::CELL_PADDING,
            'margin_right'  => $scale['margin_right'] ?? self::CELL_PADDING,
            'margin_top'    => self::TOP_PADDING,
            'margin_bottom' => self::CELL_PADDING,
            'margin_header' => 0,
            'margin_footer' => 0,
            'autoScriptToLang' => true,
            'autoLangToFont'   => true,
        ]);
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    private function getSheetPdf(array $sheet, array $label, array $show, array $options, string $level, bool $withBarcode, string $filename)
    {
        $rowSpacing    = $sheet['row_gap'] > 0 ? 0.0 : self::SHEET_ROW_SPACING;
        $contentWidth  = $sheet['cell_width'] - 2 * self::SHEET_SIDE_PADDING;
        $contentHeight = $sheet['cell_height'] - $rowSpacing;
        $scale         = $this->getScale($contentWidth, $contentHeight, $level, $show['image'], $withBarcode, $label, $show['weight'], $this->getExtraTexts($show, $label, $options));

        return PDF::loadView('labels.templates.pdf.org_stock.label_sheet', [
            'label'       => $label,
            'show'        => $show,
            'level'       => $level,
            'skoBarcode'  => $this->getSkoBarcode($label, $level, $contentWidth + 2 * self::CELL_PADDING, $contentHeight),
            'cartonBarcode' => $this->getCartonBarcode($label, $level, $sheet['cell_width'], $contentHeight),
            'customText'  => $this->getCustomText($options),
            'scale'       => $scale,
            'cells'       => $this->getCells($sheet),
            'cellWidth'   => $sheet['cell_width'],
            'cellHeight'  => $sheet['cell_height'],
            'cellPadding' => self::SHEET_SIDE_PADDING,
            'cellTopPadding' => self::TOP_PADDING + $rowSpacing / 2,
            'cellBottomPadding' => self::CELL_PADDING + $rowSpacing / 2,
            'cutGuides'   => filter_var($options['cut_guides'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'isRotated'   => $sheet['rotated'] ?? false,
        ], [], [
            'title'         => $filename,
            'format'        => $sheet['paper'] ?? 'A4',
            'orientation'   => $sheet['orientation'],
            'margin_left'   => 0,
            'margin_right'  => 0,
            'margin_top'    => 0,
            'margin_bottom' => 0,
            'margin_header' => 0,
            'margin_footer' => 0,
            'autoScriptToLang' => true,
            'autoLangToFont'   => true,
        ]);
    }

    /**
     * @return array<int, array{left: float, top: float}>
     */
    private function getCells(array $sheet): array
    {
        $cells = [];

        $isRotated = $sheet['rotated'] ?? false;
        $stepX     = ($isRotated ? $sheet['cell_height'] : $sheet['cell_width']) + $sheet['column_gap'];
        $stepY     = ($isRotated ? $sheet['cell_width'] : $sheet['cell_height']) + $sheet['row_gap'];

        for ($row = 0; $row < $sheet['rows']; $row++) {
            for ($column = 0; $column < $sheet['columns']; $column++) {
                $cells[] = [
                    'left' => $sheet['margin_left'] + $column * $stepX,
                    'top'  => $sheet['margin_top'] + $row * $stepY,
                ];
            }
        }

        return $cells;
    }

    /**
     * A field is printed only when it was asked for and the org stock actually has it, so a tick
     * left on for a value that was since cleared prints a shorter label instead of an empty line.
     *
     * @return array<string, bool>
     */
    private function getVisibleFields(array $options, array $label, string $level): array
    {
        $allowed = self::LEVEL_FIELDS[$level];

        $has = [
            'with_image'             => filled($label['image_path']),
            'with_made_in'           => filled($label['made_in']),
            'with_manufactured_by'   => filled($label['manufactured_by']),
            'with_weight'            => filled($label['weight']),
            'with_custom_text'       => filled($this->getCustomText($options)),
            'with_account_signature' => filled($label['signature']),
            'with_eu_responsible_person' => filled($label['eu_responsible_person']),
            'with_es_importer'       => filled($label['es_importer']),
            'with_ingredients'       => filled($label['materials']),
        ];

        $show = [];

        foreach ($has as $key => $hasValue) {
            $show[$key] = in_array($key, $allowed, true) && $hasValue && $this->wants($options, $key);
        }

        return [
            'image'           => $show['with_image'],
            'made_in'         => $show['with_made_in'],
            'manufactured_by' => $show['with_manufactured_by'],
            'weight'          => $show['with_weight'],
            'custom_text'     => $show['with_custom_text'],
            'signature'       => $show['with_account_signature'],
            'eu_responsible_person' => $show['with_eu_responsible_person'],
            'es_importer'     => $show['with_es_importer'],
            'materials'       => $show['with_ingredients'],
        ];
    }

    /**
     * Opening the label without saying what to put on it prints what Aurora printed by default,
     * which is everything except the signature, plus the EU responsible person. The Spanish
     * importer is only printed when asked for.
     */
    private function wants(array $options, string $key): bool
    {
        if (!array_key_exists($key, $options)) {
            return !in_array($key, ['with_account_signature', 'with_es_importer'], true);
        }

        return filter_var($options[$key], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, bool>  $show
     * @param  array<string, mixed>  $label
     * @param  array<string, mixed>  $options
     * @return array<int, string>
     */
    private function getExtraTexts(array $show, array $label, array $options): array
    {
        return array_values(array_filter([
            $show['custom_text'] ? preg_replace('/\s+/u', ' ', (string) $this->getCustomText($options)) : null,
            $show['signature'] ? str_replace("\n", ', ', $label['signature']) : null,
        ], filled(...)));
    }

    private function getCustomText(array $options): ?string
    {
        $customText = trim((string) ($options['custom_text'] ?? ''));

        return $customText === '' ? null : $customText;
    }

    private function getSizeKey(array $options, string $level): string
    {
        $size = $options['size'] ?? null;

        if (is_string($size) && in_array($size, self::LEVEL_SIZES[$level], true)) {
            return $size;
        }

        return in_array(self::DEFAULT_SIZE, self::LEVEL_SIZES[$level], true) ? self::DEFAULT_SIZE : self::LEVEL_SIZES[$level][0];
    }

    /**
     * A stock can be bought from more than one supplier, each with its own pictures and carton, so
     * the page the label was asked from names the supplier product.
     */
    private function getSupplierProduct(OrgStock $orgStock, array $options): ?SupplierProduct
    {
        $supplierProductId = $options['supplier_product'] ?? null;

        return blank($supplierProductId) ? null : GetOrgStockLabelData::make()->getSupplierProduct($orgStock, (int) $supplierProductId);
    }

    /**
     * Type is scaled off the label itself rather than listed per stock, so the seven Aurora sizes
     * and the sheet cell all read the same way and a size added later needs no new branch.
     *
     * The driver is the label's height, close to linearly, because height is what decides how many
     * lines of the signature block fit: scaling on area instead left a fully ticked 140 x 90 label
     * with its text in the top half and a band of blank paper under it. The smallest stock sets the
     * base, since 63.5 x 29.6 is the one where the header, the signature and the weight only just
     * fit, and the signature is set smaller again, as Aurora set it.
     *
     * The label is split into columns here rather than in the template, because how wide the text
     * may run depends on what is actually being printed beside it: three columns when there is a
     * picture, two when there is not, and the barcode and picture are then drawn to fill the column
     * they were given instead of keeping a size the label has outgrown.
     *
     * @param  array<string, mixed>  $label
     * @return array<string, float|int|string>
     */
    private function getScale(float $width, float $height, string $level = 'unit', bool $withImage = false, bool $withBarcode = true, array $label = [], bool $withWeight = false, array $extraTexts = []): array
    {
        $factor = min(max($height / 29.6, 1.0), 3.05);

        if ($level === 'carton') {
            $cartonFactor = $height / 69;
            $imageWidth   = $withImage ? 25.0 : 0.0;

            return [
                'header'      => round(4.25 * $cartonFactor, 2),
                'caption'     => round(5.67 * $cartonFactor, 2),
                'value'       => round(8.5 * $cartonFactor, 2),
                'small'       => round(7.0 * $cartonFactor, 2),
                'text_width'  => 100 - $imageWidth,
                'image_width' => $imageWidth,
                'image'       => round(min($width * $imageWidth / 100 * 0.9, $height * 0.45) * 3.78).'px',
            ];
        }

        /* The SKO label carries three short lines instead of a dozen, and is read off a pallet
           rather than in the hand, so its code is set several times larger and its picture is given
           the room the signature block would have taken on a unit label. */
        if ($level === 'sko') {
            /* Four parts of six to the wording and two to the picture, with the barcode run across
               the full width underneath both, which is how Aurora lays the outer packing label out. */
            $imageWidth = $withImage ? 100 / 3 : 0.0;
            $imageMm    = $width * $imageWidth / 100;
            $nameSize   = 5.0 * $factor;
            $gap        = 0.7 * $factor;

            /* The picture shares the height with the barcode and its number underneath, so it is held
               to what they leave, or the cell cuts the number off at the bottom of the label. */
            $barcodeBlockMm = $withBarcode
                ? $this->getSkoBarcodeHeightMm($height) + 2 * $gap + $nameSize * self::POINT_MM + self::SKO_BARCODE_CLEARANCE
                : 0.0;
            $imageHeightMm = $height - self::TOP_PADDING - self::CELL_PADDING - $barcodeBlockMm;

            $codeSize     = 9.0 * $factor;
            $codePaddingY = max(0.8 * $factor, 1.0);
            $codeBlockMm  = $codeSize * self::POINT_MM + 2 * $codePaddingY + $gap;
            $packedIn     = $label['packed_in'] ?? 1;
            $textSize     = $this->getSkoTextSize(
                array_filter([
                    trim(($packedIn > 1 ? $packedIn.'x ' : '').($label['name'] ?? '')),
                    ...$extraTexts,
                ], filled(...)),
                $nameSize,
                ($width - 2 * self::CELL_PADDING) * (100 - $imageWidth) / 100,
                $imageHeightMm - $codeBlockMm - count($extraTexts) * $gap
            );

            return [
                'code'               => round($codeSize, 2),
                'name'               => round($textSize, 2),
                'number'             => round($nameSize, 2),
                'text_width'         => round(100 - $imageWidth, 2),
                'image_width'        => round($imageWidth, 2),
                'image'              => round(max(min($imageMm * 0.92, $height * 0.62, $imageHeightMm), 0.0) * 3.78).'px',
                'gap'                => round($gap, 2),
                'code_padding_y'     => round($codePaddingY, 2),
                'code_padding_x'     => round(max(2.0 * $factor, 1.5), 2),
            ];
        }

        if ($width / $height >= self::WIDE_RATIO) {
            return $this->getWideUnitScale($width, $height, $factor, $withImage, $withBarcode);
        }

        if ($height <= self::SMALL_UNIT_MAX_HEIGHT) {
            return $this->getSmallUnitScale($width, $height, $factor, $withImage, $withBarcode, $label);
        }

        [$textWidth, $barcodeWidth, $imageWidth] = match (true) {
            $withImage && $withBarcode => [40.0, 32.0, 28.0],
            $withBarcode               => [55.0, 45.0, 0.0],
            $withImage                 => [70.0, 0.0, 30.0],
            default                    => [100.0, 0.0, 0.0],
        };

        $barcodeMm = $width * $barcodeWidth / 100;
        $imageMm   = min($width * $imageWidth / 100 * 0.92, $height * 0.55);

        /* On a long, low stock such as 125 x 37 the picture is held back by the height, not by its
           column, and the unused column opened a wide gap between the barcode and the picture. The
           column is trimmed to the picture and what is left goes to the wording. */
        if ($withImage) {
            $fittedImageWidth = round($imageMm / 0.92 / $width * 100, 2);
            $textWidth        = round($textWidth + $imageWidth - $fittedImageWidth, 2);
            $imageWidth       = $fittedImageWidth;
        }

        $codeSize    = 5.0 * $factor;
        $nameSize    = 4.2 * $factor;
        $bodySize    = 3.6 * $factor;
        $gap         = 0.5 * $factor;
        $barcodeSize = min(max($barcodeMm * 0.85 / 39, 0.30), 1.15);

        return [
            'code'           => round($codeSize, 2),
            'name'           => round($nameSize, 2),
            'body'           => round($bodySize, 2),
            'signature'      => round(3.5 * $factor, 2),
            'text_width'     => $textWidth,
            'barcode_width'  => $barcodeWidth,
            'image_width'    => $imageWidth,
            'barcode'        => round($barcodeSize, 2),
            'barcode_height' => $this->getUnitBarcodeHeight($width, $height, $label, $codeSize, $nameSize, $bodySize, $gap, $barcodeSize, $withWeight),
            'image'          => round($imageMm * 3.78).'px',
            'gap'            => round($gap, 2),
            'line_gap'       => round(0.30 * ($factor - 1) + 0.15, 2),
        ];
    }

    /**
     * The name, the custom text and the signature are set smaller until they fit above the barcode,
     * because a long text otherwise pushes the number under the bars off the label.
     *
     * @param  array<int, string>  $texts
     */
    private function getSkoTextSize(array $texts, float $size, float $widthMm, float $heightMm): float
    {
        while ($size > self::SKO_MIN_TEXT_SIZE) {
            $charactersPerLine = max(1, (int) floor($widthMm / ($size * self::SKO_CHARACTER_WIDTH * self::POINT_MM)));
            $lines             = array_sum(array_map(fn (string $text) => $this->countWrappedLines($text, $charactersPerLine), $texts));

            if ($lines * $size * self::SKO_LINE_HEIGHT * self::POINT_MM <= $heightMm) {
                return $size;
            }

            $size -= 0.25;
        }

        return self::SKO_MIN_TEXT_SIZE;
    }

    private function countWrappedLines(string $text, int $charactersPerLine): int
    {
        $lines = 1;
        $used  = 0;

        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $wordWidth = mb_strwidth($word);

            if ($used > 0 && $used + 1 + $wordWidth <= $charactersPerLine) {
                $used += 1 + $wordWidth;

                continue;
            }

            $lines += ($used > 0 ? 1 : 0) + intdiv(max($wordWidth - 1, 0), $charactersPerLine);
            $used   = $wordWidth % $charactersPerLine ?: min($wordWidth, $charactersPerLine);
        }

        return $lines;
    }

    /**
     * The barcode is grown into the height the header and the weight line leave free, so the bars
     * reach the foot of the label instead of stopping halfway with blank paper under them. It keeps
     * the old floor and ceiling, which hold a large stock to a barcode of sensible proportions.
     *
     * @param  array<string, mixed>  $label
     */
    private function getUnitBarcodeHeight(float $width, float $height, array $label, float $codeSize, float $nameSize, float $bodySize, float $gap, float $barcodeSize, bool $withWeight): float
    {
        $headerLines = $this->estimateHeaderLines($label, $codeSize, $nameSize, $width - 2 * self::CELL_PADDING);
        $headerMm    = $headerLines * $codeSize * self::POINT_MM * 1.2 + $gap + 0.2;
        $weightMm    = $withWeight ? $bodySize * self::POINT_MM * 1.25 + $gap : 0.0;
        $freeMm      = $height - self::TOP_PADDING - self::CELL_PADDING - $headerMm - $gap - $weightMm - self::UNIT_BARCODE_CLEARANCE;

        return round(min(max($freeMm / (self::EAN13_HEIGHT_MM * $barcodeSize), 0.70), 1.70), 2);
    }

    /**
     * @param  array<string, mixed>  $label
     */
    private function estimateHeaderLines(array $label, float $codeSize, float $nameSize, float $widthMm): int
    {
        $textMm = mb_strlen((string) ($label['code'] ?? '')) * $codeSize * 0.68 * self::POINT_MM
            + mb_strlen(' '.($label['name'] ?? '')) * $nameSize * 0.56 * self::POINT_MM;

        return max(1, (int) ceil($textMm / max($widthMm, 1.0)));
    }

    /**
     * Measured off the label Aurora printed on 63.5 x 29.6: the code, name and origin at 4.7 pt, the
     * address at 4 pt with no gap between its blocks, the text 1.2 mm from the left edge and the
     * barcode over the right 48 % of the label, 0.6 mm from the edge. The name runs the full width,
     * however long it is, and the barcode starts under its rule and grows into what is left down to
     * the foot, so a name wrapping onto a second line gives the barcode a little less height.
     *
     * @param  array<string, mixed>  $label
     * @return array<string, float|int|string>
     */
    private function getSmallUnitScale(float $width, float $height, float $factor, bool $withImage, bool $withBarcode, array $label): array
    {
        $contentWidth = $width - self::SMALL_UNIT_MARGIN_LEFT - self::SMALL_UNIT_MARGIN_RIGHT;

        $codeSize          = 4.7 * $factor;
        $nameSize          = 4.7 * $factor;
        $gap               = 0.4 * $factor;
        $codePaddingTop    = 0.57 * $factor;
        $codePaddingBottom = 0.97 * $factor;

        $nameLines = max(1, (int) ceil(mb_strlen((string) ($label['name'] ?? '')) * $nameSize * 0.52 * self::POINT_MM / $contentWidth));
        $headerMm  = $codePaddingTop + $codeSize * self::POINT_MM + $codePaddingBottom + $nameLines * $nameSize * self::POINT_MM * 1.15 + $gap + 0.2;
        $freeMm    = $height - self::TOP_PADDING - self::CELL_PADDING - $headerMm - $gap - self::SMALL_UNIT_BARCODE_CLEARANCE;

        $barcodeMm    = $withBarcode ? $width * ($withImage ? 0.4 : 0.481) : 0.0;
        $barcodeSize  = $barcodeMm / self::EAN13_WIDTH_MM;
        $barcodeWidth = $withBarcode ? round(min(($barcodeMm + 0.3) / $contentWidth * 100, 60.0), 2) : 0.0;
        $imageMm      = $withImage ? max(min($freeMm, $contentWidth * 0.18), 0.0) : 0.0;
        $imageWidth   = $withImage ? round(($imageMm + 1.0) / $contentWidth * 100, 2) : 0.0;

        return [
            'layout'              => 'small',
            'font'                => 'dejavusanscondensed',
            'margin_left'         => self::SMALL_UNIT_MARGIN_LEFT,
            'margin_right'        => self::SMALL_UNIT_MARGIN_RIGHT,
            'code'                => round($codeSize, 2),
            'name'                => round($nameSize, 2),
            'body'                => round(4.7 * $factor, 2),
            'signature'           => round(4.0 * $factor, 2),
            'text_width'          => round(100 - $barcodeWidth - $imageWidth, 2),
            'barcode_width'       => $barcodeWidth,
            'image_width'         => $imageWidth,
            'barcode'             => $withBarcode ? round($barcodeSize, 3) : 0.0,
            'barcode_height'      => $withBarcode ? round(max($freeMm, 5.0) / (self::EAN13_HEIGHT_MM * $barcodeSize), 2) : 0.0,
            'image'               => round($imageMm * 3.78).'px',
            'gap'                 => round($gap, 2),
            'code_padding_top'    => round($codePaddingTop, 2),
            'code_padding_bottom' => round($codePaddingBottom, 2),
        ];
    }

    /**
     * A long, low unit label such as 125 x 37 is laid out as Aurora printed it: the wording runs
     * down the left with the rule under the name only, a barcode sized to scan stands in the middle, and
     * the picture takes the full height of the label on the right.
     *
     * @return array<string, float|int|string>
     */
    private function getWideUnitScale(float $width, float $height, float $factor, bool $withImage, bool $withBarcode): array
    {
        $innerHeight = $height - self::TOP_PADDING - self::CELL_PADDING;
        $imageMm     = $withImage ? min($innerHeight * 0.9, $width * 0.2) : 0.0;
        $imageWidth  = $withImage ? round(($imageMm + 2.0) / $width * 100, 2) : 0.0;

        $barcodeSize  = self::WIDE_BARCODE_SIZE;
        $barcodeWidth = $withBarcode ? round((self::EAN13_WIDTH_MM * $barcodeSize + 1.5) / $width * 100, 2) : 0.0;
        $barcodeMm    = $height * 0.5;

        return [
            'layout'         => 'wide',
            'code'           => round(7.6 * $factor, 2),
            'name'           => round(6.4 * $factor, 2),
            'body'           => round(4.2 * $factor, 2),
            'signature'      => round(4.0 * $factor, 2),
            'text_width'     => round(100 - $barcodeWidth - $imageWidth, 2),
            'barcode_width'  => $barcodeWidth,
            'image_width'    => $imageWidth,
            'barcode'        => $barcodeSize,
            'barcode_height' => $withBarcode ? round($barcodeMm / (self::EAN13_HEIGHT_MM * $barcodeSize), 2) : 0.0,
            'image'          => round($imageMm * 3.78).'px',
            'gap'            => round(0.6 * $factor, 2),
            'line_gap'       => round(0.25 * $factor, 2),
        ];
    }

    /**
     * The SKO barcode runs the full width of the label, so it is drawn as a raster image at an
     * exact size in millimetres.
     *
     * A picture rather than mPDF's barcode tag, and a PNG rather than an SVG, because mPDF reserves
     * no row height for either the tag or an SVG: the number underneath ended up printed across the
     * bars. It measures a raster image correctly, which is what keeps the two apart.
     *
     * The width is rounded down to the pixel: a fraction of a millimetre over the cell and mPDF
     * shrinks the picture to fit keeping its own proportions, so the height asked for is lost and
     * the bars grow tall enough to push the number off a small label.
     *
     * @param  array<string, mixed>  $label
     * @return array{uri: string, width: string, height: string}|null
     */
    private function getSkoBarcode(array $label, string $level, float $width, float $height): ?array
    {
        $number = $label['barcode']['number'] ?? null;

        if ($level !== 'sko' || blank($number)) {
            return null;
        }

        $type = $label['barcode']['type'] === 'EAN13'
            ? BarcodeGenerator::TYPE_EAN_13
            : BarcodeGenerator::TYPE_CODE_128;

        try {
            $png = (new BarcodeGeneratorPNG())->getBarcode($number, $type, 3, 60);
        } catch (Throwable) {
            return null;
        }

        return [
            'uri'    => 'data:image/png;base64,'.base64_encode($png),
            'width'  => floor(($width - 2 * self::CELL_PADDING) * 3.78).'px',
            'height' => round($this->getSkoBarcodeHeightMm($height) * 3.78).'px',
        ];
    }

    private function getSkoBarcodeHeightMm(float $height): float
    {
        return min($height * 0.26, 20.0);
    }

    /**
     * The carton barcode is printed as CODE 128 whatever its digits, as Aurora printed it, and runs
     * across most of the label rather than the full width, leaving the quiet zones clear.
     *
     * @param  array<string, mixed>  $label
     * @return array{uri: string, width: string, height: string}|null
     */
    private function getCartonBarcode(array $label, string $level, float $width, float $height): ?array
    {
        $number = $label['barcode']['number'] ?? null;

        if ($level !== 'carton' || blank($number)) {
            return null;
        }

        try {
            $png = (new BarcodeGeneratorPNG())->getBarcode($number, BarcodeGenerator::TYPE_CODE_128, 3, 60);
        } catch (Throwable) {
            return null;
        }

        return [
            'uri'    => 'data:image/png;base64,'.base64_encode($png),
            'width'  => round(($width - 2 * self::CELL_PADDING) * 0.6 * 3.78).'px',
            'height' => round(min($height * 0.16, 14.0) * 3.78).'px',
        ];
    }

    public function rules(): array
    {
        return [
            'level'                  => ['sometimes', 'string', 'in:sko,unit,carton'],
            'standard'               => ['sometimes', 'string', 'in:unified,localised'],
            'batch'                  => ['sometimes', 'nullable', 'string', 'max:20'],
            'supplier_product'       => ['sometimes', 'nullable', 'integer'],
            'commercialised_by'      => ['sometimes', 'nullable', 'integer'],
            'with_ingredients'       => ['sometimes', 'boolean'],
            'layout'                 => ['sometimes', 'string', 'in:single,sheet'],
            'size'                   => ['sometimes', 'string', 'in:'.implode(',', array_keys(self::SIZES))],
            'with_image'             => ['sometimes', 'boolean'],
            'with_made_in'           => ['sometimes', 'boolean'],
            'with_manufactured_by'   => ['sometimes', 'boolean'],
            'with_weight'            => ['sometimes', 'boolean'],
            'with_custom_text'       => ['sometimes', 'boolean'],
            'with_account_signature' => ['sometimes', 'boolean'],
            'with_eu_responsible_person' => ['sometimes', 'boolean'],
            'with_es_importer'       => ['sometimes', 'boolean'],
            'cut_guides'             => ['sometimes', 'boolean'],
            'custom_text'            => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        $this->organisation = $request->route('organisation');

        return $this->authorizeInventory($request);
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    public function asController(Organisation $organisation, Warehouse $warehouse, OrgStock $orgStock, ActionRequest $request): Response
    {
        abort_unless($warehouse->organisation_id === $organisation->id && $orgStock->organisation_id === $organisation->id, 404);
        $request->validate($this->rules());

        return $this->handle($orgStock, $request->input('level', 'unit'), $request->all());
    }
}
