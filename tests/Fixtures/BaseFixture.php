<?php

namespace Tests\Fixtures;

class BaseFixture
{
    #[Tagged('inheritedConst')]
    public const INHERITED_CONST = 'inherited_const';

    #[Tagged('inheritedProperty')]
    public string $inheritedProperty = 'inherited_property';

    #[Tagged('inherited')]
    public function inherited(): void {}
}
