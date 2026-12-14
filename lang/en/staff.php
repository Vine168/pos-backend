<?php

declare(strict_types=1);

// BO-Staff.
return [
    'summary' => ':people across :branches',
    'people' => '{0} No people|{1} 1 person|[2,*] :n people',
    'branches' => '{1} 1 branch|[2,*] :n branches',
    'add' => 'Add staff',
    'list' => 'Staff · :n',
    'pin_note' => 'Staff sign in on the POS with a 4–6 digit PIN',
    'all' => 'All',
    'last_active' => 'Last active',
    'never' => 'Never',
    'today_at' => 'Today :time',
    'yesterday' => 'Yesterday',
    'statuses' => [
        'active' => 'Active',
        'locked' => 'Locked (wrong PINs)',
        'inactive' => 'Turned off',
    ],
    'roles' => [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'cashier' => 'Cashier',
        'waiter' => 'Waiter',
        'kitchen' => 'Kitchen',
    ],
    'perm' => [
        'title' => 'Roles & permissions',
        'permission' => 'Permission',
        'sell' => 'Sell and take payment',
        'discount' => 'Discount',
        'refund' => 'Refund or void',
        'close_shift' => 'Close shift',
        'reports' => 'View reports',
        'products' => 'Edit products & prices',
        'staff' => 'Manage staff',
        'billing' => 'Billing & subscription',
        'yes' => 'Yes',
        'no' => 'No',
        'pin' => 'Manager PIN',
        'any' => 'Any',
        'up_to' => 'Up to :pct%',
        'note' => '“Manager PIN” lets staff start the action; a manager approves on the same device. Every approval is logged with both names. The cashier discount limit is set in Settings.',
    ],
];
