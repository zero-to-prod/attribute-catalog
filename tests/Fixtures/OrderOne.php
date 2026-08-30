<?php

namespace Tests\Fixtures;

class OrderOne
{
    #[Tagged('one.alpha')]
    public function alpha(): void {}

    #[Tagged('one.beta')]
    public function beta(): void {}
}
