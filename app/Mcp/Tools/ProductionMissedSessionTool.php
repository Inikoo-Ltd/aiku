<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 21:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Actions\Production\ManufactureTaskSession\AddMissedManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\Json\GetMissedManufactureTaskSessionSteps;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Models\HumanResources\Employee;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * The assistant's way into Performance → Add missed session (INI-738): the same action, the same checks and the
 * same permission as the button. A preview runs the save and rolls it back, so the user sees the hours, band and
 * pay, and every refusal or warning, before anything is kept.
 */
#[Description('Adds a missed session in a production: work an artisan did on a job step but never recorded on the tablet, as a supervisor does with Factory → Artisans → Performance → Add missed session. With only production it lists the artisans and the job steps with something left to make (step_id, label, quantity_left). With artisan, step_id, started_at, ended_at and quantity_made it previews the session (hours, band, pay) and saves nothing. Call again with confirm=true and request_text only after the user confirmed in their own words. Times are local factory times (YYYY-MM-DD HH:MM). It counts for the job and is paid like a session recorded on the tablet, within the hours the artisan clocked. It must fit in what is left on the step: a finished step needs the job quantity raised first. Shared mixes, batches combined with other lines, a step someone has open on the tablet and overlaps with the artisan\'s other sessions are refused. Warnings (not_paid: outside the shift or the clocked hours; impossible_rate: far over the step\'s target) are refused until called again with accept naming them, which only the user may agree to. A week locked for payroll needs lock_reason and only the accountant or the production manager. To undo, the supervisor presses Void on the session. Only for users enrolled for production through their assistant who are floor supervisors, run the production\'s operations or edit accounting.')]
class ProductionMissedSessionTool extends Tool
{
    use WithMcpPermissions;

    private const array WARNINGS = [
        'not_paid'        => 'not_paid_confirmed',
        'impossible_rate' => 'impossible_rate_confirmed',
    ];

    public function handle(Request $request): Response
    {
        $request->validate([
            'production'    => ['required', 'string'],
            'artisan'       => ['sometimes', 'string', 'max:255'],
            'step_id'       => ['sometimes', 'integer'],
            'started_at'    => ['sometimes', 'date'],
            'ended_at'      => ['sometimes', 'date'],
            'quantity_made' => ['sometimes', 'numeric', 'min:0'],
            'note'          => ['sometimes', 'nullable', 'string', 'max:1000'],
            'lock_reason'   => ['sometimes', 'nullable', 'string', 'max:1000'],
            'confirm'       => ['sometimes', 'boolean'],
            'request_text'  => ['required_if:confirm,true', 'string', 'max:4000'],
            'accept'        => ['sometimes', 'array'],
            'accept.*'      => ['string'],
        ]);

        $user = $request->user();
        if (!$user?->can_use_mcp_production) {
            return Response::error('Production through the assistant is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
        }

        $identifier = strtolower((string) $request->string('production'));
        $production = Production::whereRaw('lower(slug) = ?', [$identifier])->orWhereRaw('lower(code) = ?', [$identifier])->first();
        if (!$production || !$this->canAdd($user, $production)) {
            $options = Production::orderBy('id')->get()
                ->filter(fn (Production $production) => $this->canAdd($user, $production))
                ->map(fn (Production $production) => ['slug' => $production->slug, 'code' => $production->code, 'name' => $production->name])
                ->values();

            return $this->notFoundError('production', (string) $request->string('production'), $options, $request);
        }

        $timezone = ManufacturePayrollAdjustment::timezone($production);
        $artisans = $this->artisans($production, $timezone);

        if (!$request->has('artisan') && !$request->has('step_id')) {
            return Response::json([
                'production' => $production->code,
                'timezone'   => $timezone,
                'artisans'   => $artisans->pluck('contact_name')->values(),
                'steps'      => GetMissedManufactureTaskSessionSteps::make()->handle($production, null),
            ]);
        }

        $missing = array_diff(['artisan', 'step_id', 'started_at', 'ended_at', 'quantity_made'], array_keys(array_filter($request->all(), fn ($value) => $value !== null)));
        if ($missing) {
            return Response::error('Missing: '.implode(', ', $missing).'. Nothing was changed.');
        }

        $name     = mb_strtolower(trim((string) $request->string('artisan')));
        $matches  = Employee::where('organisation_id', $production->organisation_id)->where('state', EmployeeStateEnum::WORKING)->get(['id', 'contact_name'])->filter(fn (Employee $employee) => str_contains(mb_strtolower((string) $employee->contact_name), $name))->values();
        $employee = $matches->first(fn (Employee $employee) => mb_strtolower((string) $employee->contact_name) === $name) ?? ($matches->count() === 1 ? $matches->first() : null);
        if (!$employee) {
            return Response::error(($matches->isEmpty() ? "Nobody working in {$production->organisation->code} is called {$request->string('artisan')}." : 'More than one person matches: '.$matches->pluck('contact_name')->implode(', ').'.')
                .' Artisans on the tablet lately: '.$artisans->pluck('contact_name')->implode(', ').'. Nothing was changed.');
        }

        $accepted  = (array) $request->get('accept', []);
        $modelData = [
            'employee_id'            => $employee->id,
            'job_order_item_task_id' => $request->integer('step_id'),
            'started_at'             => Carbon::parse((string) $request->string('started_at'), $timezone)->toIso8601String(),
            'ended_at'               => Carbon::parse((string) $request->string('ended_at'), $timezone)->toIso8601String(),
            'quantity_made'          => (float) $request->get('quantity_made'),
            'note'                   => $request->get('note'),
            'lock_reason'            => $request->get('lock_reason'),
        ];
        foreach (self::WARNINGS as $code => $flag) {
            $modelData[$flag] = in_array($code, $accepted, true);
        }

        $confirm = $request->boolean('confirm');
        DB::beginTransaction();
        try {
            $session = AddMissedManufactureTaskSession::make()->action($production, $modelData, $user)->refresh();
            $summary = $this->summary($session, $employee, $timezone);
            $confirm ? DB::commit() : DB::rollBack();
        } catch (ValidationException $exception) {
            DB::rollBack();

            return $this->refusal($exception);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        if (!$confirm) {
            return Response::json(['preview' => $summary, 'saved' => false, 'next' => 'Show this to the user. Only if they confirm in their own words, call again with the same arguments plus confirm=true and request_text.']);
        }

        return Response::json(['saved' => $summary + ['session_id' => $session->id], 'undo' => 'A supervisor presses Void on this session in Factory → Artisans → Performance.']);
    }

    private function canAdd(User $user, Production $production): bool
    {
        return $user->authTo([
            'org-supervisor.'.$production->organisation_id,
            "productions_operations.{$production->id}.orchestrate",
            "accounting.{$production->organisation_id}.edit",
        ]);
    }

    /**
     * @return Collection<int, Employee>
     */
    private function artisans(Production $production, string $timezone): Collection
    {
        $today = now($timezone);

        return Employee::whereIn('id', HydrateManufactureArtisanDays::rosterEmployeeIds($production, $today->copy()->subWeeks(2)->startOfDay(), $today->copy()->endOfDay()))
            ->orderBy('contact_name')
            ->get(['id', 'contact_name']);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ManufactureTaskSession $session, Employee $employee, string $timezone): array
    {
        $task = $session->jobOrderItemTask;

        return [
            'artisan'       => $employee->contact_name,
            'step'          => $task->jobOrder->reference.' · '.$task->jobOrderItem->artefact->code.' · '.$task->stepName(),
            'started_at'    => $session->started_at->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
            'ended_at'      => $session->ended_at->copy()->setTimezone($timezone)->format('Y-m-d H:i'),
            'quantity_made' => (float) $session->quantity_made,
            'hours'         => (float) $session->hours,
            'band'          => $session->band_code,
            'pay'           => $session->pay === null ? null : (float) $session->pay,
            'left_on_step'  => max(0, round((float) $task->refresh()->quantity_required - (float) $task->quantity_made, 3)),
        ];
    }

    private function refusal(ValidationException $exception): Response
    {
        $errors   = $exception->validator->errors();
        $warnings = array_intersect(array_keys(self::WARNINGS), $errors->keys());
        if ($warnings && count($warnings) === count($errors->keys())) {
            return Response::error('Nothing was changed. Show the user these warnings in plain words: '
                .collect($warnings)->map(fn (string $code) => "[{$code}] ".rtrim(str_replace(['. Save again to keep these times', ', or save again to keep these times', ', save again if this is right'], '', $errors->first($code)), '.').'.')->implode(' ')
                .' Only if the user, having read them, says to go ahead, call again with the same arguments plus accept: ['.collect($warnings)->map(fn ($code) => "\"{$code}\"")->implode(', ').'].');
        }

        return Response::error(collect($errors->all())->map(fn (string $message) => rtrim($message, '.').'.')->implode(' ').' Nothing was changed.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'production'    => $schema->string()->description('Production slug or code, e.g. awa')->required(),
            'artisan'       => $schema->string()->description('The artisan\'s name, as listed'),
            'step_id'       => $schema->integer()->description('step_id of a job step from the list'),
            'started_at'    => $schema->string()->description('Local factory time the work started, YYYY-MM-DD HH:MM'),
            'ended_at'      => $schema->string()->description('Local factory time the work ended, YYYY-MM-DD HH:MM'),
            'quantity_made' => $schema->number()->description('How many were made, in the step\'s unit'),
            'note'          => $schema->string()->description('Optional note shown on the session'),
            'lock_reason'   => $schema->string()->description('Only for a week locked for payroll: why it is changed now'),
            'confirm'       => $schema->boolean()->description('true to save, only after the user confirmed the preview in their own words'),
            'request_text'  => $schema->string()->description('The user\'s request, verbatim; required with confirm'),
            'accept'        => $schema->array()->items($schema->string())->description('Warning codes the user has read and agreed to (not_paid, impossible_rate), exactly as a previous refusal listed them. Never send one the user has not seen'),
        ];
    }
}
