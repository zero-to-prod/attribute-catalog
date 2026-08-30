<?php

namespace Tests\Fixtures;

class OrderTwo
{
    #[Tagged('two.alpha')]
    public function alpha(): void {}

    #[Tagged('two.beta')]
    public function beta(): void {}
}
