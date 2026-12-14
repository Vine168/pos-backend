<?php

declare(strict_types=1);

return [
    'BusinessType' => ['cafe' => 'Café', 'bubble_tea' => 'Bubble tea shop', 'restaurant' => 'Restaurant', 'minimart' => 'Mini-mart', 'other' => 'Other'],
    'TenantStatus' => ['active' => 'Active', 'suspended' => 'Suspended'],
    'Module' => ['core' => 'Core POS', 'cafe' => 'Café', 'restaurant' => 'Restaurant', 'retail' => 'Retail', 'qr_menu' => 'QR menu'],
    'Currency' => ['usd' => 'US dollar ($)', 'khr' => 'Riel (៛)'],
    'UserRole' => ['super_admin' => 'Super admin', 'owner' => 'Owner', 'manager' => 'Manager'],
    'StaffRole' => ['manager' => 'Manager', 'cashier' => 'Cashier', 'waiter' => 'Waiter', 'kitchen' => 'Kitchen'],
    'DeviceType' => ['pos' => 'POS', 'kitchen' => 'Kitchen display', 'customer_display' => 'Customer display'],
    'RoundingMode' => ['half_up' => 'Nearest (halves up)', 'up' => 'Always up', 'down' => 'Always down'],
    'OrderStatus' => ['open' => 'Open', 'sent' => 'Sent to kitchen', 'paid' => 'Paid', 'voided' => 'Voided', 'refunded' => 'Refunded'],
    'OrderSource' => ['pos' => 'POS', 'waiter' => 'Waiter', 'qr' => 'QR menu'],
    'OrderType' => ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'],
    'KitchenStatus' => ['pending' => 'Pending', 'sent' => 'Sent', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served', 'cancelled' => 'Cancelled'],
    'StockMovementType' => ['sale' => 'Sale', 'receive' => 'Received', 'adjust' => 'Adjustment', 'count' => 'Stock count', 'return' => 'Customer return'],
    'PaymentMethod' => ['cash' => 'Cash', 'khqr' => 'KHQR', 'card' => 'Card', 'other' => 'Other'],
    'PaymentStatus' => ['pending' => 'Pending', 'confirmed' => 'Paid', 'failed' => 'Failed', 'expired' => 'Expired'],
    'DiscountType' => ['percent' => 'Percent', 'amount' => 'Amount'],
    'CashMovementType' => ['in' => 'Cash in', 'out' => 'Cash out'],
    'SubscriptionStatus' => ['trialing' => 'Trial', 'active' => 'Active', 'past_due' => 'Payment overdue', 'suspended' => 'Suspended', 'cancelled' => 'Cancelled'],
    'BillingInterval' => ['month' => 'Monthly', 'year' => 'Yearly'],
    'SubscriptionInvoiceStatus' => ['open' => 'To pay', 'paid' => 'Paid', 'void' => 'Void'],
    'SuspensionReason' => ['billing' => 'Unpaid invoice', 'cancelled' => 'Subscription cancelled', 'manual' => 'Suspended by the platform'],
    'TaxDocumentType' => ['receipt' => 'Receipt', 'invoice' => 'Tax invoice', 'credit_note' => 'Credit note'],
    'EInvoiceStatus' => ['none' => 'Not sent', 'pending' => 'Waiting to send', 'submitted' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'failed' => 'Failed'],
];
