<?php

namespace Tests\Fixtures;

#[Table('kinds')]
#[Tagged('classDeclaration')]
class Kinds
{
    #[Tagged('classConstant')]
    public const version = 3;

    public const untagged = 'untagged';

    #[Tagged('property')]
    public string $name = 'kinds';

    public string $untouched = 'untouched';

    #[Tagged('method')]
    public function handle(#[Tagged('parameter')] int $id = 0): int
    {
        return $id;
    }
}
