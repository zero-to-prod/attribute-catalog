<?php

use Pest\Rector\Set\PestSetList;
use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\LevelSetList;
use ZeroToProd\LaravelRector\Rector\ForbidCommentPhraseRector;
use ZeroToProd\LaravelRector\Rector\ForbidKeywordUsageRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withConfiguredRule(ForbidCommentPhraseRector::class, [
        ForbidCommentPhraseRector::PHRASES => [
            '/@?todo\b/i',
        ],
    ])
    ->withConfiguredRule(ForbidKeywordUsageRector::class, [
        'keywords' => [
            'match',
        ],
        'leave_todo' => true,
        'todo_comment' => '// TODO: replace this match expression with a PHP attribute',
    ])
    ->withSets([
        PestSetList::CODING_STYLE,
        LevelSetList::UP_TO_PHP_84,
    ]);
