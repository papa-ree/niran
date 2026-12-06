<?php

namespace Bale\Niran\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array monitors()
 * @method static array|null monitor(string|int|null $id)
 * @method static \Illuminate\Support\Carbon|null lastFetchedAt()
 * @method static bool configured()
 *
 * @see \Bale\Niran\Niran
 */
class Niran extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'niran';
    }
}
