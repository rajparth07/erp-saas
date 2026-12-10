<?php

/*
|--------------------------------------------------------------------------
| Architecture rules
|--------------------------------------------------------------------------
|
| Guard rails enforced on every test run. Module-boundary rules for
| app/Domain are added when the first domain module lands (milestone 2.2).
|
*/

arch('application code contains no debugging calls')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r', 'die', 'exit'])
    ->not->toBeUsed();

arch('PHP best practices')->preset()->php();

arch('security best practices')->preset()->security();

arch('controllers stay thin and are not used outside the HTTP layer')
    ->expect('App\Http\Controllers')
    ->toHaveSuffix('Controller')
    ->toOnlyBeUsedIn('App\Http');

arch('models extend Eloquent')
    ->expect('App\Models')
    ->toExtend('Illuminate\Database\Eloquent\Model')
    ->ignoring('App\Models\Concerns');
