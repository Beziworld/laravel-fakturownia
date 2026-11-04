<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Fakturownia')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Fakturownia\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Fakturownia\Exceptions')
    ->toExtend('Beziworld\Fakturownia\Exceptions\FakturowniaException')
    ->ignoring('Beziworld\Fakturownia\Exceptions\FakturowniaException');
