<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Support\Navigation;
use PHPUnit\Framework\TestCase;

class NavigationTest extends TestCase
{
    public function test_owner_sees_all_eight_modules(): void
    {
        $this->assertCount(8, Navigation::for(Role::Owner));
    }

    public function test_cashier_does_not_see_administration_or_purchasing(): void
    {
        $labels = array_column(Navigation::for(Role::Cashier), 'label');

        $this->assertNotContains('Administration', $labels);
        $this->assertNotContains('Purchasing', $labels);
        $this->assertContains('Sales', $labels);
    }
}
