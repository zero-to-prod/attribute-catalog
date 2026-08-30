<?php

namespace Tests\Fixtures;

trait TaggingTrait
{
    #[Tagged('trait')]
    public function fromTrait(): void {}
}
