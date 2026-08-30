<?php

namespace Tests\Fixtures;

enum Palette: string
{
    #[ThemeLabel('Light')]
    case light = 'light';

    #[Tagged('first')]
    #[Tagged('second')]
    case dark = 'dark';

    #[ThemeLabel('System')]
    case system = 'system';
}
