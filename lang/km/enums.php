<?php

declare(strict_types=1);

// TODO(i18n): native Khmer review
return [
    'BusinessType' => ['cafe' => 'ហាងកាហ្វេ', 'bubble_tea' => 'ហាងតែគុជ', 'restaurant' => 'ភោជនីយដ្ឋាន', 'minimart' => 'ម៉ាតតូច', 'other' => 'ផ្សេងៗ'],
    'TenantStatus' => ['active' => 'សកម្ម', 'suspended' => 'ផ្អាក'],
    'Module' => ['core' => 'POS មូលដ្ឋាន', 'cafe' => 'ហាងកាហ្វេ', 'restaurant' => 'ភោជនីយដ្ឋាន', 'retail' => 'លក់រាយ', 'qr_menu' => 'ម៉ឺនុយ QR'],
    'Currency' => ['usd' => 'ដុល្លារ ($)', 'khr' => 'រៀល (៛)'],
    'UserRole' => ['super_admin' => 'អ្នកគ្រប់គ្រងប្រព័ន្ធ', 'owner' => 'ម្ចាស់ហាង', 'manager' => 'អ្នកគ្រប់គ្រង'],
    'StaffRole' => ['manager' => 'អ្នកគ្រប់គ្រង', 'cashier' => 'អ្នកគិតលុយ', 'waiter' => 'អ្នករត់តុ', 'kitchen' => 'ផ្ទះបាយ'],
    'DeviceType' => ['pos' => 'POS', 'kitchen' => 'អេក្រង់ផ្ទះបាយ', 'customer_display' => 'អេក្រង់អតិថិជន', 'waiter' => 'ឧបករណ៍អ្នករត់តុ'],
    'RoundingMode' => ['half_up' => 'ជិតបំផុត (ពាក់កណ្តាលឡើង)', 'up' => 'ឡើងជានិច្ច', 'down' => 'ចុះជានិច្ច'],
    'OrderStatus' => ['open' => 'បើក', 'sent' => 'បានផ្ញើទៅផ្ទះបាយ', 'paid' => 'បានបង់', 'voided' => 'បានលុបចោល', 'refunded' => 'បានសងប្រាក់វិញ'],
    'OrderSource' => ['pos' => 'POS', 'waiter' => 'អ្នករត់តុ', 'qr' => 'ម៉ឺនុយ QR'],
    'OrderType' => ['dine_in' => 'ញ៉ាំនៅហាង', 'takeaway' => 'ខ្ចប់', 'delivery' => 'ដឹកជញ្ជូន'],
    'KitchenStatus' => ['pending' => 'រង់ចាំ', 'sent' => 'បានផ្ញើ', 'preparing' => 'កំពុងរៀបចំ', 'ready' => 'រួចរាល់', 'served' => 'បានបម្រើ', 'cancelled' => 'បានបោះបង់'],
    'StockMovementType' => ['sale' => 'លក់', 'receive' => 'ទទួលស្តុក', 'adjust' => 'កែតម្រូវ', 'count' => 'រាប់ស្តុក', 'return' => 'អតិថិជនប្រគល់វិញ'],
    'PaymentMethod' => ['cash' => 'សាច់ប្រាក់', 'khqr' => 'KHQR', 'card' => 'កាត', 'other' => 'ផ្សេងៗ'],
    'PaymentStatus' => ['pending' => 'កំពុងរង់ចាំ', 'confirmed' => 'បានបង់', 'failed' => 'បរាជ័យ', 'expired' => 'ផុតកំណត់'],
    'DiscountType' => ['percent' => 'ភាគរយ', 'amount' => 'ចំនួនទឹកប្រាក់'],
    'CashMovementType' => ['in' => 'ដាក់ប្រាក់ចូល', 'out' => 'ដកប្រាក់ចេញ'],
    'SubscriptionStatus' => ['trialing' => 'សាកល្បង', 'active' => 'សកម្ម', 'past_due' => 'ហួសកាលកំណត់បង់ប្រាក់', 'suspended' => 'បានផ្អាក', 'cancelled' => 'បានលុបចោល'],
    'BillingInterval' => ['month' => 'ប្រចាំខែ', 'year' => 'ប្រចាំឆ្នាំ'],
    'SubscriptionInvoiceStatus' => ['open' => 'ត្រូវបង់', 'paid' => 'បានបង់', 'void' => 'ចាត់ទុកជាមោឃៈ'],
    'SuspensionReason' => ['billing' => 'វិក្កយបត្រមិនទាន់បង់', 'cancelled' => 'ការជាវត្រូវបានលុបចោល', 'manual' => 'ផ្អាកដោយវេទិកា'],
    'TaxDocumentType' => ['receipt' => 'បង្កាន់ដៃ', 'invoice' => 'វិក្កយបត្រអាករ', 'credit_note' => 'កំណត់ត្រាឥណទាន'],
    'EInvoiceStatus' => ['none' => 'មិនបានផ្ញើ', 'pending' => 'កំពុងរង់ចាំផ្ញើ', 'submitted' => 'បានផ្ញើ', 'accepted' => 'បានទទួលយក', 'rejected' => 'បានបដិសេធ', 'failed' => 'បរាជ័យ'],
    'OtpPurpose' => ['signup' => 'ចុះឈ្មោះ', 'login' => 'ចូល', 'reset' => 'កំណត់ពាក្យសម្ងាត់ឡើងវិញ'],
    'OtpChannel' => ['sms' => 'SMS', 'telegram' => 'Telegram'],
    'PrinterConnection' => ['wifi' => 'Wi-Fi / LAN', 'bluetooth' => 'ប៊្លូធូស', 'usb' => 'USB', 'builtin' => 'ភ្ជាប់មកជាមួយ'],
    'PrinterRole' => ['receipts' => 'វិក្កយបត្រ', 'kitchen' => 'សំបុត្រផ្ទះបាយ', 'both' => 'វិក្កយបត្រ + ផ្ទះបាយ'],
    'KhqrMethod' => ['bakong' => 'បាគង (NBC)', 'bank' => 'KHQR អាជីវករនៃធនាគារខ្ញុំ', 'gateway' => 'ច្រកទូទាត់'],
    'QrPayMode' => ['counter' => 'បង់នៅបញ្ជរ', 'now' => 'បង់ឥឡូវតាម KHQR'],
    'QrAcceptMode' => ['manual' => 'ខ្ញុំទទួលការកម្មង់នីមួយៗ', 'auto' => 'ទទួលដោយស្វ័យប្រវត្តិ'],
];
