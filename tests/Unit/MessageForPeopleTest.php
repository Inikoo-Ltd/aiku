<?php

/*
 * Author Louis Perez
 * Created on 09-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

use App\Actions\Helpers\MessageForPeople;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('errors meant for people keep their words, and database, PHP and code-like errors become a plain sentence', function () {
    $fallback = __('Something went wrong. Please try again.');
    $sql      = new QueryException('aiku', 'select * from "staff_alerts" where "staff_alerts"."resolution_message_id" in (?)', [1], new PDOException('SQLSTATE[42703]: Undefined column: 7 ERROR: column staff_alerts.resolution_message_id does not exist'));

    expect(MessageForPeople::of(ValidationException::withMessages(['quantity' => 'Pick at most 4.'])))->toBe('Pick at most 4.')
        ->and(MessageForPeople::of(new HttpException(403, 'You cannot change this order.')))->toBe('You cannot change this order.')
        ->and(MessageForPeople::of(new RuntimeException('This order is already dispatched.')))->toBe('This order is already dispatched.')
        ->and(MessageForPeople::of($sql))->toBe($fallback)
        ->and(MessageForPeople::of(new HttpException(500, 'Server exploded')))->toBe($fallback)
        ->and(MessageForPeople::of(new TypeError('Argument #1 must be of type int, null given')))->toBe($fallback)
        ->and(MessageForPeople::of((new ModelNotFoundException())->setModel('App\Models\Ordering\Order', [5])))->toBe($fallback)
        ->and(MessageForPeople::of(new RuntimeException('Call to a member function name() on null')))->toBe($fallback)
        ->and(MessageForPeople::of(new RuntimeException('Failed at /home/forge/aiku/app/Models/User.php line 12')))->toBe($fallback)
        ->and(MessageForPeople::of(new RuntimeException('')))->toBe($fallback)
        ->and(MessageForPeople::of(new RuntimeException('SQLSTATE[HY000]'), 'The item was not added.'))->toBe('The item was not added.');
});
