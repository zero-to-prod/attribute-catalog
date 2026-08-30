<?php

namespace Tests\Fixtures;

use PHPUnit\Framework\Attributes\Test;

/**
 * Tagged with an attribute declared in a vendor package.
 */
class VendorTagged
{
    #[Test]
    public function fromVendor(): void {}
}
