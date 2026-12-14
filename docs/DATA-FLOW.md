# OkayNAuto data flows

For the data-flow diagrams (DFD). Each process below is one screen or form in the app; the data stores are the
tables in [DATABASE.md](DATABASE.md). Every process that changes data also writes `audit_logs` (left out of the
lists below to keep them short).

## External entities

| Entity | Who | Gives the system | Gets from the system |
|---|---|---|---|
| Owner | Store owner, full access | Approvals (discounts, cancellations, credit exceptions, corrections), purchase orders, settings, users | Reports, profit, audit trail, backups |
| Cashier | Counter staff | Sales, returns, pending-item releases | Receipts, change due |
| Inventory/Billing staff | Office staff | Deliveries, stock adjustments and counts, customer payments, customers | Stock levels, statements, receivables |
| Customer | Walk-in or trusted (credit) customer | Cash or check, returned items | Receipt, Statement of Account, refund |
| Supplier | Supplier and its agent | Delivered items, invoice | Purchase order, check payment, returned items |

## Processes (level 1)

| # | Process | Input from | Reads | Writes |
|---|---|---|---|---|
| 1.0 | Sign in and manage users | Owner, all staff | `users`, `role_permissions` | `users`, `sign_in_attempts`, `role_permissions` |
| 2.0 | Manage products and stock | Inventory/Billing staff, Owner | `categories`, `products`, `settings` | `products`, `product_conversions`, `product_prices`, `stock_movements`, `stock_counts`, `stock_count_lines`, `stock_alerts` |
| 3.0 | Manage suppliers | Owner | `suppliers`, `products` | `suppliers`, `supplier_agents`, `supplier_products` |
| 4.0 | Order and receive stock | Owner, Inventory/Billing staff, Supplier | `purchase_orders`, `supplier_products`, `products` | `purchase_orders`, `purchase_order_lines`, `deliveries`, `delivery_lines`, `supplier_invoices`, `stock_movements`, `products`, `product_prices` |
| 4.1 | Return to supplier | Inventory/Billing staff | `deliveries`, `delivery_lines`, `products` | `supplier_returns`, `supplier_return_lines`, `stock_movements`, `products` (a credit lowers the invoice's balance; it is calculated, not stored) |
| 5.0 | Pay suppliers | Owner | `supplier_invoices` | `supplier_payments` |
| 6.0 | Sell | Cashier, Customer | `products`, `customers`, `settings` | `sales`, `sale_items`, `stock_movements`, `products`, `customers` (credit exception used) |
| 6.1 | Release pending items | Cashier | `sale_items`, `products` | `sale_releases`, `stock_movements`, `products` |
| 6.2 | Cancel a sale | Cashier (request), Owner (decision) | `sales`, `sale_items` | `sales`, `stock_movements`, `products` |
| 6.3 | Return or exchange | Cashier, Customer | `sales`, `sale_items` | `sale_returns`, `sale_return_items`, `stock_movements`, `products` |
| 7.0 | Manage customers and credit | Inventory/Billing staff, Owner | `customers`, `sales`, `customer_payments` | `customers` |
| 7.1 | Receive and correct payments | Inventory/Billing staff, Customer | `sales`, `sale_items`, `customer_payments`, `customer_refunds` | `customer_payments`, `customer_payment_corrections`, `customer_refunds` |
| 7.2 | Issue Statements of Account | Inventory/Billing staff, Owner | `customers`, `sales`, `sale_items`, `sale_return_items`, `customer_payments`, `customer_refunds`, `statement_corrections` | `statement_corrections` (owner only) |
| 8.0 | Reports and dashboard | Owner, staff | All module tables (read only) | Nothing |
| 9.0 | Settings and audit trail | Owner | `settings`, `audit_logs` | `settings` |
| 10.0 | Back up and restore | Owner, daily schedule | `backups`, `backup_schedule` | `backups`, `backup_restores`, `backup_schedule` |

## Main flows, step by step

- **Buying stock:** Owner makes a purchase order (4.0) → Supplier delivers → staff receive the delivery (4.0): accepted
  items become `stock_movements` that raise `products.stock`, a new cost goes to `product_prices`, and the delivery's
  invoice goes to `supplier_invoices` → Owner pays it by check (5.0, `supplier_payments`).
- **Selling:** Cashier rings up a sale (6.0): `sales` + `sale_items` with the price and cost of that moment; what is on
  hand is released through `stock_movements`, the rest stays pending until 6.1. A credit sale goes on the customer's
  balance.
- **Billing:** At month-end a Statement of Account (7.2) lists the customer's credit sales, payments and refunds. A
  payment (7.1) pays the oldest receipts first; any excess is an advance for the next credit sales. Which receipt a
  payment paid is calculated, not stored.
- **Low stock** (the trigger comes with the database-programming work): a `stock_movements` row that takes a product to its low-stock level raises a `stock_alerts` row; a
  delivery that restocks it resolves the alert. The dashboard and the Inventory report list them.
