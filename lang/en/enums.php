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
];
