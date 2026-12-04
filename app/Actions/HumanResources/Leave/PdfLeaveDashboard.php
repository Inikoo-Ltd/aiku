<?php

namespace App\Actions\HumanResources\Leave;

use App\Actions\HumanResources\Leave\UI\DashboardLeave;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesAuthorisation;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Symfony\Component\HttpFoundation\Response;

class PdfLeaveDashboard extends OrgAction
{
    use WithHumanResourcesAuthorisation;

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'employee_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:64'],
            'search' => ['nullable', 'string', 'max:255'],
            'sort_by' => ['nullable', 'string', 'in:name,last_name,first_name,department'],
        ];
    }

    /**
     * @param array{year: int, month: int, employee_id?: int|null, type?: string|null, department?: string|null, search?: string|null, sort_by?: string|null} $filters
     */
    public function handle(Organisation $organisation, array $filters): Response
    {
        $grid = DashboardLeave::make()->monthGrid($organisation, $filters);

        $pdf = PDF::loadView('hr.pdf.leave-dashboard', [
            'grid' => $grid,
            'department' => $filters['department'] ?? null,
            'surnameFirst' => !in_array($filters['sort_by'] ?? 'last_name', ['first_name', 'name']),
        ], [], [
            'title' => $grid['title'],
            'format' => 'A4-L',
            'margin_left' => 6,
            'margin_right' => 6,
            'margin_top' => 6,
            'margin_bottom' => 6,
        ]);

        $filename = str($grid['title'])->slug().'.pdf';

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$filename.'"');
    }

    public function asController(Organisation $organisation, ActionRequest $request): Response
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $this->validatedData);
    }
}
