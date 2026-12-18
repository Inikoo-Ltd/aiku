<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 30 Sep 2026 12:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Chat\ClaudeRoutine\SaveClaudeRoutine;
use App\Actions\Chat\ClaudeRoutine\UI\ShowClaudeDashboard;
use App\Actions\Chat\ClaudeRoutine\UI\ShowClaudeRuns;
use App\Actions\Chat\Staff\Assistant\SaveVerbaAgent;
use App\Actions\Chat\Staff\Assistant\UI\ShowVerbaAgents;
use App\Actions\Chat\UI\IndexChatAuraQuestions;
use App\Actions\Helpers\AI\UI\ShowAiDashboard;
use App\Actions\Helpers\AI\UI\ShowAiFeature;
use App\Actions\Helpers\AI\UI\ShowAiSpending;
use App\Actions\Web\ShoppingAssistant\UI\ShowShoppingAssistantConversation;
use App\Actions\Web\ShoppingAssistant\UI\ShowShoppingAssistantPerformance;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', ShowAiDashboard::class)->name('dashboard');
Route::get('/spending', ShowAiSpending::class)->name('spending');
Route::get('/claude', ShowClaudeDashboard::class)->name('claude.dashboard');
Route::post('/claude/routines', SaveClaudeRoutine::class)->name('claude.routines.save');
Route::get('/claude/jobs/{job}', [ShowClaudeRuns::class, 'inJob'])->name('claude.jobs.show');
Route::get('/claude/accounts/{account}', [ShowClaudeRuns::class, 'inAccount'])->name('claude.accounts.show');
Route::get('/verba-agents', ShowVerbaAgents::class)->name('verba_agents.index');
Route::post('/verba-agents', SaveVerbaAgent::class)->name('verba_agents.store');
Route::post('/verba-agents/{verbaAgent}', SaveVerbaAgent::class)->name('verba_agents.update');
Route::get('/features/{feature}', ShowAiFeature::class)->name('features.show');
Route::get('/shopping-assistant', ShowShoppingAssistantPerformance::class)->name('shopping_assistant.show');
Route::get('/shopping-assistant/conversations/{conversation:ulid}', ShowShoppingAssistantConversation::class)->name('shopping_assistant.conversations.show');
Route::get('/aura/questions', IndexChatAuraQuestions::class)->name('aura.questions');
