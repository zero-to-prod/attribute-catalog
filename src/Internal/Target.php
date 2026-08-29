<?php

namespace Zerotoprod\AttributeCatalog\Internal;

/** @internal */
enum Target
{
    case classDeclaration;
    case classConstant;
    case enumCase;
    case property;
    case method;
    case parameter;
}
