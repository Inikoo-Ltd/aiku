<?php

/*
 * author Louis Perez
 * created on 17-04-2026-15h-59m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

use App\Actions\Fulfilment\PalletReturn\UI\IndexPalletReturns;
use App\Actions\Fulfilment\PalletReturn\UI\ShowPalletReturn;
use App\Actions\Fulfilment\PalletReturn\UI\ShowPalletReturnsBacklog;
use App\Actions\Fulfilment\PalletReturn\UI\ShowStoredItemReturn;
use Illuminate\Support\Facades\Route;

Route::prefix('return-backlog')->as('pallet-returns-backlog.')->group(function () {
    Route::prefix('wholesale/')->as('wholesale.')->group(function () {
        Route::get('/', ShowPalletReturnsBacklog::class)->name('index');
        Route::get('/{palletReturn}', ShowPalletReturn::class)->name('pallet-returns.show');
    });


    Route::prefix('dropship/')->as('dropship.')->group(function () {
        Route::get('/', [ShowPalletReturnsBacklog::class, 'inDropshipping'])->name('index');
        Route::get('/{palletReturn}', ShowStoredItemReturn::class)->name('pallet-returns.show');
    });


});
