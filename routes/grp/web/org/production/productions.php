<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 06 May 2024 19:13:51 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Production\PartnerShippingList\SetToProduceItemPreparing;
use App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems;
use App\Actions\Production\PartnerShippingList\UnassignToProduceItems;
use App\Actions\Production\PartnerShippingList\DismissToProduceItems;
use App\Actions\Production\PartnerShippingList\StoreJobOrdersForMixes;
use App\Actions\Production\Artisan\GetJobArtisanSuggestions;
use App\Actions\Production\Artisan\SetArtisanWorkAreas;
use App\Actions\Production\WorkArea\DeleteWorkArea;
use App\Actions\Production\WorkArea\StoreWorkArea;
use App\Actions\Production\WorkArea\UpdateWorkArea;
use App\Actions\Production\Artisan\SetArtisanAgency;
use App\Actions\Production\Artisan\SetArtisanGuru;
use App\Actions\Production\Artisan\SetArtisanPayType;
use App\Actions\Production\Artisan\ToggleArtisanInRoster;
use App\Actions\Production\PartnerShippingList\UI\IndexPartnerShippingList;
use App\Actions\Production\PartnerShippingList\PrePickPartnerShoppingListItems;
use App\Actions\Production\PartnerShippingList\StorePartnerOrderFromBay;
use App\Actions\Production\Restock\QueueArtefactsToProduce;
use App\Actions\Production\Restock\UI\ShowToRestock;
use App\Actions\Production\PartnerShippingList\UI\GetProductionQueueCounts;
use App\Actions\Production\PartnerShippingList\UI\IndexPrePickList;
use App\Actions\Procurement\OrgPartner\UI\GetPartnerRescueLeftOut;
use App\Actions\Production\Intervention\PrepareInterventionOrder;
use App\Actions\Production\Intervention\UI\IndexInterventions;
use App\Actions\Production\Artefact\UI\CreateArtefact;
use App\Actions\Production\Artefact\UI\ShowDevelopmentRoom;
use App\Actions\Production\ArtefactDepartment\UI\CreateArtefactDepartment;
use App\Actions\Production\ArtefactDepartment\UI\EditArtefactDepartment;
use App\Actions\Production\ArtefactDepartment\UI\IndexArtefactDepartments;
use App\Actions\Production\ArtefactFamily\UI\CreateArtefactFamily;
use App\Actions\Production\ArtefactFamily\UI\EditArtefactFamily;
use App\Actions\Production\ArtefactFamily\UI\IndexArtefactFamilies;
use App\Actions\Production\ArtefactFamily\UI\ShowArtefactFamily;
use App\Actions\Production\ArtefactDepartment\UI\ShowArtefactDepartment;
use App\Actions\Production\Artefact\SetArtefactAsMix;
use App\Actions\Production\Artefact\UI\EditArtefact;
use App\Actions\Production\Artefact\Label\UI\IndexArtefactLabels;
use App\Actions\Production\Artefact\UI\IndexArtefacts;
use App\Actions\Production\Artefact\UI\ShowArtefact;
use App\Actions\Production\JobOrder\FinishJobOrderFromBoard;
use App\Actions\Production\JobOrder\StoreManualJobOrder;
use App\Actions\Production\JobOrder\UI\IndexJobOrders;
use App\Actions\Production\JobOrder\UI\ShowJobOrder;
use App\Actions\Production\JobOrder\PdfJobOrder;
use App\Actions\Production\JobOrder\PdfFillPackingSlips;
use App\Actions\Production\JobOrderItemTask\UI\ShowManufactureFloor;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\MaterialRequest\UI\IndexDayMaterialsCheck;
use App\Actions\Production\ManufactureTaskSession\ExportManufacturePayroll;
use App\Actions\Production\ManufactureTaskSession\UI\IndexArtisans;
use App\Actions\Production\ManufactureDayPlan\UI\ShowManufactureDayPlan;
use App\Actions\Production\ManufactureDayPlan\UI\ShowManufactureDayPlanResults;
use App\Actions\Production\ManufactureArtisanDay\SetManufactureHoursTolerance;
use App\Actions\Production\ManufactureArtisanDay\SetManufacturePaidTimeRule;
use App\Actions\Production\ManufactureOvertime\RecordManufactureToilTaken;
use App\Actions\Production\ManufactureOvertime\SetManufactureOvertime;
use App\Actions\Production\ManufactureOvertime\SetManufactureToilRatio;
use App\Actions\Production\ManufactureBreak\SetManufactureBreakOverrunTolerance;
use App\Actions\Production\ManufactureTaskSession\SetManufactureShortPreparationMinutes;
use App\Actions\Production\ManufacturePayBand\SetManufacturePayBandsVisibleToArtisans;
use App\Actions\Production\ManufactureArtisanDay\UI\IndexManufactureArtisanDays;
use App\Actions\Production\ManufacturePayrollAdjustment\UI\IndexManufacturePayrollAdjustments;
use App\Actions\Production\ManufactureTaskSession\UI\ShowManufacturePayroll;
use App\Actions\Production\ManufactureTaskSession\UI\ShowManufacturePayrollArtisan;
use App\Actions\Production\ManufactureTaskSession\UI\ShowMyManufacturePerformance;
use App\Actions\Production\ManufactureTask\UI\CreateManufactureTask;
use App\Actions\Production\ManufactureTask\UI\EditManufactureTask;
use App\Actions\Production\ManufactureTask\UI\IndexManufactureTasks;
use App\Actions\Production\ManufactureTask\UI\ShowManufactureTask;
use App\Actions\Production\Production\UI\CreateProduction;
use App\Actions\Production\Production\UI\EditProduction;
use App\Actions\Production\Production\UI\IndexProductions;
use App\Actions\Production\Production\UI\ShowProduction;
use App\Actions\Production\Production\UI\ShowArtisansDashboard;
use App\Actions\Production\Production\UI\ShowCraftsDashboard;
use App\Actions\Production\Production\UI\ShowOperationsDashboard;
use App\Actions\Production\RawMaterial\ExportRawMaterials;
use App\Actions\Production\RawMaterial\UI\CreateRawMaterial;
use App\Actions\Production\RawMaterial\UI\EditRawMaterial;
use App\Actions\Production\RawMaterial\UI\IndexRawMaterials;
use App\Actions\Production\RawMaterial\UI\ShowRawMaterial;
use Illuminate\Support\Facades\Route;

Route::get('/', IndexProductions::class)->name('index');
Route::get('create', CreateProduction::class)->name('create');

Route::prefix('{production}')
    ->group(function () {
        Route::get('', ShowProduction::class)->name('show');
        Route::get('edit', EditProduction::class)->name('edit');

        Route::name('show')
            ->group(function () {
                Route::get('floor', ShowManufactureFloor::class)->name('.floor');
                Route::get('floor/my-performance', ShowMyManufacturePerformance::class)->name('.floor.my_performance');

                Route::name('.operations.')->prefix('operations')
                    ->group(function () {
                        Route::get('', ShowOperationsDashboard::class)->name('dashboard');
                        Route::get('day-plan', IndexJobOrderPlan::class)->name('day_plan');
                        Route::get('day-plan/proposal', ShowManufactureDayPlan::class)->name('day_plan_proposal');
                        Route::get('day-plan/results', ShowManufactureDayPlanResults::class)->name('day_plan_results');
                        Route::get('materials-check', IndexDayMaterialsCheck::class)->name('materials_check');
                        Route::get('job-orders', IndexJobOrders::class)->name('job-orders.index');
                        Route::get('job-orders/{jobOrder}', ShowJobOrder::class)->name('job-orders.show');
                        Route::get('job-orders/{jobOrder}/pdf', PdfJobOrder::class)->name('job-orders.pdf');
                        Route::get('job-orders/{jobOrder}/packing-slips', PdfFillPackingSlips::class)->name('job-orders.packing_slips');
                        Route::post('partner-orders/{orgPartner:id}', StorePartnerOrderFromBay::class)->name('partner_orders.store')->withoutScopedBindings();
                        Route::get('manufacture-tasks', IndexManufactureTasks::class)->name('manufacture_tasks.index');
                        Route::get('manufacture-tasks/create', CreateManufactureTask::class)->name('manufacture_tasks.create');
                        Route::get('manufacture-tasks/{manufactureTask}', ShowManufactureTask::class)->name('manufacture_tasks.show');
                        Route::get('manufacture-tasks/{manufactureTask}/edit', EditManufactureTask::class)->name('manufacture_tasks.edit');
                    });

                Route::name('.artisans.')->prefix('artisans')
                    ->group(function () {
                        Route::get('', ShowArtisansDashboard::class)->name('dashboard');
                        Route::get('performance', IndexArtisans::class)->name('index');
                        Route::get('daily-hours', IndexManufactureArtisanDays::class)->name('daily_hours');
                        Route::post('daily-hours/tolerance', SetManufactureHoursTolerance::class)->name('daily_hours.tolerance');
                        Route::post('daily-hours/paid-time', SetManufacturePaidTimeRule::class)->name('daily_hours.paid_time');
                        Route::post('daily-hours/overtime', SetManufactureOvertime::class)->name('daily_hours.overtime');
                        Route::post('daily-hours/toil-taken', RecordManufactureToilTaken::class)->name('daily_hours.toil_taken');
                        Route::post('daily-hours/toil-ratio', SetManufactureToilRatio::class)->name('daily_hours.toil_ratio');
                        Route::post('performance/break-overrun-tolerance', SetManufactureBreakOverrunTolerance::class)->name('break_overrun_tolerance');
                        Route::post('performance/short-preparation', SetManufactureShortPreparationMinutes::class)->name('short_preparation');
                        Route::get('changes-after-lock', IndexManufacturePayrollAdjustments::class)->name('changes_after_lock');
                        Route::get('payroll', ShowManufacturePayroll::class)->name('payroll');
                        Route::get('payroll/export', ExportManufacturePayroll::class)->name('payroll.export');
                        Route::post('payroll/pay-bands-visible', SetManufacturePayBandsVisibleToArtisans::class)->name('payroll.pay_bands_visible');
                        Route::get('payroll/{user:id}', ShowManufacturePayrollArtisan::class)->name('payroll.show')->withoutScopedBindings();
                        Route::patch('{employee:id}/pay-type', SetArtisanPayType::class)->name('pay_type.update')->withoutScopedBindings();
                        Route::patch('{employee:id}/guru', SetArtisanGuru::class)->name('guru.update')->withoutScopedBindings();
                        Route::patch('{employee:id}/agency', SetArtisanAgency::class)->name('agency.update')->withoutScopedBindings();
                        Route::patch('{employee:id}/work-areas', SetArtisanWorkAreas::class)->name('work_areas.update')->withoutScopedBindings();
                        Route::post('work-areas', StoreWorkArea::class)->name('work_areas.store');
                        Route::patch('work-areas/{workArea:id}', UpdateWorkArea::class)->name('work_areas.patch')->withoutScopedBindings();
                        Route::delete('work-areas/{workArea:id}', DeleteWorkArea::class)->name('work_areas.delete')->withoutScopedBindings();
                    });

                Route::name('.to_produce.')->prefix('to-produce')
                    ->group(function () {
                        Route::get('', [IndexPartnerShippingList::class, 'board'])->name('index');
                        Route::get('list', IndexPartnerShippingList::class)->name('list');
                        Route::get('by-artisan', [IndexPartnerShippingList::class, 'byArtisan'])->name('by_artisan');
                        Route::get('by-category', [IndexPartnerShippingList::class, 'byFamily'])->name('by_category');
                        Route::get('for', [IndexPartnerShippingList::class, 'byFor'])->name('by_for');
                        Route::get('mixes', [IndexPartnerShippingList::class, 'mixes'])->name('mixes');
                        Route::post('mixes/job-orders', StoreJobOrdersForMixes::class)->name('mixes.job_orders.store');
                        Route::get('job-artisan-suggestions', GetJobArtisanSuggestions::class)->name('job_artisan_suggestions');
                        Route::post('job-orders', StoreJobOrdersFromToProduceItems::class)->name('job_orders.store');
                        Route::post('manual-job-order', StoreManualJobOrder::class)->name('manual_job_order.store');
                        Route::post('job-orders/finish', FinishJobOrderFromBoard::class)->name('job_orders.finish');
                        Route::post('items/preparing', SetToProduceItemPreparing::class)->name('items.preparing');
                        Route::post('items/unassign', UnassignToProduceItems::class)->name('items.unassign');
                        Route::post('items/cant-be-done', DismissToProduceItems::class)->name('items.cant_be_done');
                        Route::post('artisans/{employee:id}/hide', [ToggleArtisanInRoster::class, 'hide'])->name('artisans.hide')->withoutScopedBindings();
                        Route::post('artisans/{employee:id}/show', [ToggleArtisanInRoster::class, 'show'])->name('artisans.show')->withoutScopedBindings();
                    });

                Route::get('queue-counts', GetProductionQueueCounts::class)->name('.queue_counts');

                Route::name('.to_restock.')->prefix('to-restock')
                    ->group(function () {
                        Route::get('', ShowToRestock::class)->name('index');
                        Route::post('queue', QueueArtefactsToProduce::class)->name('queue');
                    });

                Route::name('.pre_pick.')->prefix('pre-pick')
                    ->group(function () {
                        Route::get('', IndexPrePickList::class)->name('index');
                        Route::post('', PrePickPartnerShoppingListItems::class)->name('pick');
                        Route::post('all', [PrePickPartnerShoppingListItems::class, 'everything'])->name('all');
                    });

                Route::name('.intervention.')->prefix('intervention')
                    ->group(function () {
                        Route::get('', IndexInterventions::class)->name('index');
                        Route::post('{orgPartner:id}/order', PrepareInterventionOrder::class)->name('order')->withoutScopedBindings();
                        Route::get('{orgPartner:id}/left-out', [GetPartnerRescueLeftOut::class, 'inIntervention'])->name('left_out')->withoutScopedBindings();
                    });

                Route::name('.crafts.')->prefix('crafts')
                    ->group(function () {
                        Route::get('', ShowCraftsDashboard::class)->name('dashboard');

                        Route::get('raw-materials', IndexRawMaterials::class)->name('raw_materials.index');
                        Route::get('raw-materials/export', ExportRawMaterials::class)->name('raw_materials.export');
                        Route::get('raw-materials/create', CreateRawMaterial::class)->name('raw_materials.create');
                        Route::get('raw-materials/{rawMaterial}', ShowRawMaterial::class)->name('raw_materials.show');
                        Route::get('raw-materials/{rawMaterial}/edit', EditRawMaterial::class)->name('raw_materials.edit');

                        Route::get('labels', IndexArtefactLabels::class)->name('labels.index');

                        Route::get('development', ShowDevelopmentRoom::class)->name('development');

                        Route::get('artefacts', IndexArtefacts::class)->name('artefacts.index');
                        Route::get('artefacts/create', CreateArtefact::class)->name('artefacts.create');
                        Route::get('artefacts/{artefact}', ShowArtefact::class)->name('artefacts.show');
                        Route::get('artefacts/{artefact}/edit', EditArtefact::class)->name('artefacts.edit');
                        Route::post('artefacts/{artefact}/mix', SetArtefactAsMix::class)->name('artefacts.mix');

                        Route::get('artefact-departments', IndexArtefactDepartments::class)->name('artefact_departments.index');
                        Route::get('artefact-departments/create', CreateArtefactDepartment::class)->name('artefact_departments.create');
                        Route::get('artefact-departments/{artefactDepartment}', ShowArtefactDepartment::class)->name('artefact_departments.show');
                        Route::get('artefact-departments/{artefactDepartment}/edit', EditArtefactDepartment::class)->name('artefact_departments.edit');

                        Route::get('artefact-families', IndexArtefactFamilies::class)->name('artefact_families.index');
                        Route::get('artefact-families/create', CreateArtefactFamily::class)->name('artefact_families.create');
                        Route::get('artefact-families/{artefactFamily}', ShowArtefactFamily::class)->name('artefact_families.show');
                        Route::get('artefact-families/{artefactFamily}/edit', EditArtefactFamily::class)->name('artefact_families.edit');





                    });
            });
    });
