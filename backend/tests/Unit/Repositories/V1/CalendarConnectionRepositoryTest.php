<?php

use App\Models\CalendarConnection;
use App\Repositories\V1\CalendarConnectionRepository;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('returns the calendar selected by its configured name', function () {
    $calendar = new CalendarConnection;
    $model = Mockery::mock(CalendarConnection::class);
    $query = Mockery::mock(Builder::class);
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('name', 'Aloware Demo')->andReturnSelf();
    $query->shouldReceive('orderBy')->once()->with('id')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andReturn($calendar);

    $result = (new CalendarConnectionRepository($model))->findByName('Aloware Demo');

    expect($result)->toBe($calendar);
});

test('propagates a missing calendar instead of returning null', function () {
    $model = Mockery::mock(CalendarConnection::class);
    $query = Mockery::mock(Builder::class);
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('name', 'Missing')->andReturnSelf();
    $query->shouldReceive('orderBy')->once()->with('id')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andThrow(ModelNotFoundException::class);

    expect(fn () => (new CalendarConnectionRepository($model))->findByName('Missing'))
        ->toThrow(ModelNotFoundException::class);
});

test('runs the operation after locking its calendar inside a transaction', function () {
    $calendar = new CalendarConnection;
    $model = Mockery::mock(CalendarConnection::class);
    $query = Mockery::mock(Builder::class);
    $connection = Mockery::mock(Connection::class);
    $model->shouldReceive('getConnection')->once()->andReturn($connection);
    $connection->shouldReceive('transaction')->once()->with(Mockery::type(Closure::class))
        ->andReturnUsing(fn (Closure $operation) => $operation());
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('name', 'Aloware Demo')->andReturnSelf();
    $query->shouldReceive('lockForUpdate')->once()->andReturnSelf();
    $query->shouldReceive('orderBy')->once()->with('id')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andReturn($calendar);
    $operation = Mockery::mock();
    $operation->shouldReceive('run')->once()->with($calendar)->andReturn('result');

    $result = (new CalendarConnectionRepository($model))->withLock('Aloware Demo', fn (CalendarConnection $locked) => $operation->run($locked));

    expect($result)->toBe('result');
});

test('does not run the operation when its calendar cannot be locked because it is missing', function () {
    $model = Mockery::mock(CalendarConnection::class);
    $query = Mockery::mock(Builder::class);
    $connection = Mockery::mock(Connection::class);
    $model->shouldReceive('getConnection')->once()->andReturn($connection);
    $connection->shouldReceive('transaction')->once()->with(Mockery::type(Closure::class))
        ->andReturnUsing(fn (Closure $operation) => $operation());
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('name', 'Missing')->andReturnSelf();
    $query->shouldReceive('lockForUpdate')->once()->andReturnSelf();
    $query->shouldReceive('orderBy')->once()->with('id')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andThrow(ModelNotFoundException::class);
    $operation = Mockery::mock();
    $operation->shouldNotReceive('run');

    expect(fn () => (new CalendarConnectionRepository($model))->withLock('Missing', fn ($calendar) => $operation->run($calendar)))
        ->toThrow(ModelNotFoundException::class);
});

test('propagates an exception from the locked operation to the transaction', function () {
    $calendar = new CalendarConnection;
    $model = Mockery::mock(CalendarConnection::class);
    $query = Mockery::mock(Builder::class);
    $connection = Mockery::mock(Connection::class);
    $model->shouldReceive('getConnection')->once()->andReturn($connection);
    $connection->shouldReceive('transaction')->once()->with(Mockery::type(Closure::class))
        ->andReturnUsing(fn (Closure $operation) => $operation());
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('name', 'Aloware Demo')->andReturnSelf();
    $query->shouldReceive('lockForUpdate')->once()->andReturnSelf();
    $query->shouldReceive('orderBy')->once()->with('id')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andReturn($calendar);

    expect(fn () => (new CalendarConnectionRepository($model))->withLock('Aloware Demo', function () {
        throw new RuntimeException('Operation failed.');
    }))->toThrow(RuntimeException::class, 'Operation failed.');
});
