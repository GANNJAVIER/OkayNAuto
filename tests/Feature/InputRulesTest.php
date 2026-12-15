<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Client request (Dec 2026): phones are digits only, TINs are numbers in the
 * 000-000-000-000 format, emails must be real addresses, money has at most two
 * decimal places, and unit names are words. Each form cleans what it can
 * (spaces, dashes, capital letters) and refuses the rest with a clear message.
 */
class InputRulesTest extends TestCase
{
    private const SUPPLIER = ['name' => 'Marikina Parts Hub', 'payment_term' => 'net30', 'phone' => '0917 555 0100'];

    private const PRODUCT = [
        'name' => 'Brake Fluid DOT4', 'sku' => 'BRK-FLD-D4', 'category' => 'Brake Pads', 'brand' => 'Prestone',
        'unit' => 'bottle', 'cost' => 150, 'markup' => 25, 'stock' => 0, 'low_stock_level' => 4,
    ];

    public function test_supplier_phone_tin_and_email_are_cleaned_and_saved(): void
    {
        $this->post('/suppliers', self::SUPPLIER + [
            'tin' => '123456789000', 'email' => 'Orders@Marikina-Parts.example',
            'agents' => [['name' => 'Jun dela Cruz', 'role' => 'Sales agent', 'phone' => '(0918) 555-0177']],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Marikina Parts Hub', 'phone' => '09175550100', 'tin' => '123-456-789-000', 'email' => 'orders@marikina-parts.example',
        ]);
        $this->assertDatabaseHas('supplier_agents', ['name' => 'Jun dela Cruz', 'phone' => '09185550177']);
    }

    public function test_supplier_refuses_letters_in_phone_and_tin_and_a_bad_email(): void
    {
        $this->post('/suppliers', ['phone' => '0917-CALL-ME', 'tin' => 'ABC-DEF-GHI-000', 'email' => 'orders@', 'agents' => [['name' => 'Jun 2', 'phone' => '12']]] + self::SUPPLIER)
            ->assertSessionHasErrors(['phone', 'tin', 'email', 'agents.0.name', 'agents.0.phone']);

        foreach (['12345', '1234567890123456', '12-34-56'] as $tin) {
            $this->post('/suppliers', ['tin' => $tin] + self::SUPPLIER)->assertSessionHasErrors('tin');
        }
        foreach (['091', '09171234567890', '+63 917 abc'] as $phone) {
            $this->post('/suppliers', ['phone' => $phone] + self::SUPPLIER)->assertSessionHasErrors('phone');
        }
        foreach (['name@example', 'two@@example.com', 'name example.com'] as $email) {
            $this->post('/suppliers', ['email' => $email] + self::SUPPLIER)->assertSessionHasErrors('email');
        }
        $this->post('/suppliers', ['name' => '12345'] + self::SUPPLIER)->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('suppliers', ['name' => 'Marikina Parts Hub']);
    }

    public function test_international_and_landline_numbers_are_accepted(): void
    {
        $this->post('/suppliers', ['phone' => '+63 917 555 0100'] + self::SUPPLIER)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('suppliers', ['name' => 'Marikina Parts Hub', 'phone' => '+639175550100']);

        $this->put('/suppliers/1', ['name' => 'Northstar', 'payment_term' => 'net120', 'phone' => '(02) 8555-0164'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('suppliers', ['id' => 1, 'phone' => '0285550164']);
    }

    public function test_users_and_customers_follow_the_same_rules(): void
    {
        $this->post('/admin/users', ['name' => 'R2 D2', 'phone' => 'none', 'email' => 'r2@'])
            ->assertSessionHasErrors(['name', 'phone', 'email']);

        $this->post('/billing/customers', ['name' => 'Dela Paz Motors', 'contact_person' => 'Jose 3', 'phone' => '0917-abc', 'owner_approved' => '1'])
            ->assertSessionHasErrors(['contact_person', 'phone']);
    }

    public function test_money_has_at_most_two_decimal_places(): void
    {
        $this->post('/inventory/products', ['cost' => '150.555'] + self::PRODUCT)->assertSessionHasErrors('cost');
        $this->post('/inventory/products', ['cost' => '150.55'] + self::PRODUCT)->assertSessionHasNoErrors();
    }

    public function test_unit_names_are_words(): void
    {
        $this->post('/inventory/products', ['unit' => '12', 'conversions' => [['unit' => '#box', 'quantity' => 12]]] + self::PRODUCT)
            ->assertSessionHasErrors(['unit', 'conversions.0.unit']);
        $this->post('/inventory/products', ['conversions' => [['unit' => 'box', 'quantity' => 999999999999]]] + self::PRODUCT)
            ->assertSessionHasErrors('conversions.0.quantity');
        $this->assertDatabaseMissing('products', ['sku' => 'BRK-FLD-D4']);
    }

    public function test_delivery_quantities_have_a_ceiling(): void
    {
        $this->post('/purchasing/deliveries', ['order_id' => 62, 'lines' => [8 => ['accepted' => 99999999999, 'rejected' => -1, 'unit_cost' => 290]]])
            ->assertSessionHasErrors(['lines.8.accepted', 'lines.8.rejected']);
    }
}
