<?php

namespace App\Access;

/**
 * The fixed permission list (ACC-11) and the defaults every new business starts with (ACC-12).
 */
final class DefaultAccess
{
    public const ADMIN_ROLE = 'Admin';

    public const OWNER_JOB_TITLE = 'Owner';

    /** key => [module, description] */
    public const PERMISSIONS = [
        'staff.view' => ['access', 'View staff'],
        'staff.manage' => ['access', 'Add, edit and remove staff'],
        'users.view' => ['access', 'View user logins'],
        'users.manage' => ['access', 'Invite, edit and disable users'],
        'roles.view' => ['access', 'View roles'],
        'roles.manage' => ['access', 'Manage roles and per-user permissions'],
        'products.view' => ['catalogue', 'View products'],
        'products.manage' => ['catalogue', 'Add, edit and remove products'],
        'prices.manage' => ['catalogue', 'Manage prices and promotions'],
        'customers.view' => ['customers', 'View customers'],
        'customers.manage' => ['customers', 'Add and edit customers'],
        'sales.create' => ['sales', 'Start sales'],
        'sales.complete' => ['sales', 'Complete sales'],
        'sales.discount' => ['sales', 'Give manual discounts'],
        'invoices.view' => ['invoices', 'View invoices'],
        'invoices.manage' => ['invoices', 'Create and send invoices'],
        'invoices.void' => ['invoices', 'Void invoices'],
        'payments.record' => ['payments', 'Record payments'],
        'returns.create' => ['returns', 'Record returns'],
        'returns.approve' => ['returns', 'Approve returns'],
        'refunds.issue' => ['returns', 'Issue refunds'],
        'deliveries.view' => ['deliveries', 'View deliveries'],
        'deliveries.assign' => ['deliveries', 'Assign deliveries to drivers'],
        'deliveries.update' => ['deliveries', 'Update delivery status'],
        'reports.view' => ['reports', 'View reports'],
    ];

    /** name => [description, permission keys]; ['*'] means every permission */
    public const ROLES = [
        'Admin' => ['Full access to the business', ['*']],
        'Manager' => ['Runs the shop day to day', [
            'staff.view', 'users.view', 'roles.view',
            'products.view', 'products.manage', 'prices.manage',
            'customers.view', 'customers.manage',
            'sales.create', 'sales.complete', 'sales.discount',
            'invoices.view', 'invoices.manage', 'invoices.void', 'payments.record',
            'returns.create', 'returns.approve', 'refunds.issue',
            'deliveries.view', 'deliveries.assign', 'deliveries.update',
            'reports.view',
        ]],
        'Salesperson' => ['Serves customers at the till', [
            'products.view', 'customers.view', 'customers.manage',
            'sales.create', 'sales.complete', 'sales.discount',
            'invoices.view', 'returns.create',
        ]],
        'Accountant' => ['Looks after invoices and money', [
            'products.view', 'customers.view',
            'invoices.view', 'invoices.manage', 'invoices.void', 'payments.record',
            'returns.create', 'refunds.issue', 'reports.view',
        ]],
        'Driver' => ['Delivers orders', [
            'customers.view', 'deliveries.view', 'deliveries.update',
        ]],
    ];

    /** name => is_driver */
    public const JOB_TITLES = [
        'Owner' => false,
        'Manager' => false,
        'Sales assistant' => false,
        'Accountant' => false,
        'Delivery driver' => true,
    ];

    /** @return list<string> */
    public static function permissionKeys(): array
    {
        return array_keys(self::PERMISSIONS);
    }
}
