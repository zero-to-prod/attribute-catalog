<?php

namespace Tests\Fixtures;

use Fixtures\Route;
use Fixtures\ThemeLabel;

enum TaggedFixture: string
{
    #[ThemeLabel]
    #[Route('home')]
    case home = '/home';

    #[Route('dashboard')]
    case dashboard = '/dashboard';
}
