<?php

namespace Tests\Fixtures;

class BaseFixture
{
    #[Tagged('inherited')]
    public function inherited(): void {}
}
