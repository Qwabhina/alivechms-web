<?php
declare(strict_types=1);

namespace AliveChMS\Core\Identity;

/** Shared by the demo seeder, migration and access checks. */
final class PermissionCatalog
{
    public const FINANCE = [
        'budgets.view'=>'Browse budgets, items and decisions',
        'budgets.create'=>'Create draft budgets',
        'budgets.edit'=>'Edit draft budgets and their line items',
        'budgets.submit'=>'Submit budgets for review',
        'budgets.approve'=>'Approve or reject submitted budgets',
        'finances.reports'=>'Read branch financial reports',
        'expenses.edit'=>'Edit or cancel pending expenses',
    ];

    public const SETTINGS = [
        'branches.view'=>'Browse branches and contact details',
        'branches.create'=>'Create branches',
        'branches.edit'=>'Edit branch details and time zones',
        'branches.archive'=>'Deactivate or restore branches',
        'fiscal_years.view'=>'Browse fiscal years by branch',
        'fiscal_years.create'=>'Create draft fiscal years',
        'fiscal_years.edit'=>'Edit draft fiscal years',
        'fiscal_years.activate'=>'Activate a draft fiscal year',
        'fiscal_years.close'=>'Close an active fiscal year permanently',
        'fiscal_years.delete'=>'Delete unused draft fiscal years',
        'reference_data.view'=>'Browse reference lists',
        'reference_data.create'=>'Add reference values',
        'reference_data.edit'=>'Edit, deactivate or restore reference values',
        'reference_data.delete'=>'Remove unused reference values',
    ];

    public static function group(string $key): ?string
    {
        return match (explode('.', $key)[0]) {
            'branches','fiscal_years','reference_data','settings'=>'Settings',
            'users','roles','audit','view_roles'=>'Administration',
            'finances','expenses','pledges','contributions','budgets'=>'Finance',
            'members','visitors','families','milestones'=>'People',
            'groups','volunteers'=>'Groups & Volunteers',
            'events','attendance'=>'Events & Attendance',
            'documents','assets','sermons'=>'Resources',
            'reports'=>'Dashboard & Reports',
            default=>null,
        };
    }

    public static function description(string $key): string
    {
        return self::FINANCE[$key] ?? self::SETTINGS[$key] ?? match ($key) {
            'reports.super_admin'=>'Access the Super Admin dashboard',
            'view_roles'=>'View individual role details',
            'users.manage'=>'Manage system access and credentials',
            'roles.manage'=>'Manage roles and assign permissions',
            'audit.view'=>'Browse system-wide audit history',
            'groups.manage'=>'Create, edit and remove groups',
            'finances.view'=>'View financial records',
            'settings.edit'=>'Update general settings',
            'groups.create','groups.edit'=>'Legacy grant retained for compatibility',
            default=>ucfirst(str_replace('_',' ',explode('.',$key)[1] ?? 'view')).' '.str_replace('_',' ',explode('.',$key)[0]),
        };
    }
}
