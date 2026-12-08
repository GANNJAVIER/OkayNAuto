<?php

namespace App\Enums;

/**
 * Suppliers are never deleted; an inactive supplier keeps its history
 * but cannot be picked for new purchase orders.
 */
enum SupplierStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return $this === self::Active ? 'success' : 'secondary';
    }
}
