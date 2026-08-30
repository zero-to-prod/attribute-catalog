<?php

namespace Tests\Fixtures;

class MisplacedFixture
{
    #[Misplaced]
    public function wrong(): void {}
}
