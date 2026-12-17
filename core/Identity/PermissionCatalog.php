<?php
declare(strict_types=1);

namespace AliveChMS\Core\Identity;

/** Shared by the demo seeder, migration and access checks. */
final class PermissionCatalog
{
    // Replacement grants are copied only from a role's existing permissions.
    public const REPLACEMENTS = [
        'roles.manage'=>['roles.view','roles.create','roles.edit','roles.delete','roles.grant','roles.assign'],
        'users.manage'=>['users.view','users.create','users.activate','users.deactivate','users.reset','users.revoke'],
        'groups.manage'=>['groups.create','groups.edit','groups.delete','groups.add','groups.remove'],
        'visitors.manage'=>['visitors.follow','visitors.visit','visitors.convert'],
        'milestones.manage'=>['milestones.create','milestones.edit','milestones.archive'],
        'volunteers.manage'=>['volunteers.create','volunteers.end','volunteers.edit'],
        'templates.manage'=>['templates.create','templates.edit','templates.archive'],
        'assets.manage'=>['assets.create','assets.edit','assets.retire'],
        'maintenance.manage'=>['maintenance.create','maintenance.edit'],
        'sermons.manage'=>['sermons.create','sermons.edit','sermons.archive'],
        'communications.compose'=>['communications.create','communications.edit'],
        'pledges.record_payment'=>['pledges.pay'],
        'documents.manage_all'=>['documents.override'],
        'reports.super_admin'=>['reports.dashboard'],
        'view_roles'=>['roles.view'],
        'members.view'=>['members.view','families.view'],
        'members.create'=>['members.create','families.create'],
        'members.edit'=>['members.edit','families.edit','families.add','families.remove','families.relationship'],
        'members.delete'=>['members.delete','families.delete'],
        'events.edit'=>['events.edit','events.assign','events.remove','events.complete'],
        'expenses.edit'=>['expenses.edit','expenses.cancel','expenses.upload','expenses.remove'],
        'budgets.edit'=>['budgets.edit','budgets.add','budgets.remove'],
        'reports.view'=>[],
        'reports.'=>[],
        'finances.reports'=>['reports.income','reports.variance','reports.spending','reports.giving','reports.balance'],
    ];

    public static function actions(): array
    {
        return array_unique(array_merge(...array_values(self::REPLACEMENTS)));
    }

    public const OPERATIONS = [
        'milestones.view'=>'View member milestones',
        'volunteers.view'=>'View volunteer qualifications',
        'attendance.view'=>'View member attendance registers',
        'attendance.record'=>'Record and correct attendance',
        'visitors.convert'=>'Link visitors to registered members',
        'communications.view'=>'Read messages and their audiences',
        'communications.simulate'=>'Simulate delivery without contacting recipients',
        'communications.send'=>'Queue live deliveries when enabled by the installation',
        'communications.history'=>'View individual delivery history',
        'templates.view'=>'Read message templates',
        'assets.view'=>'View inventory and assigned custodians',
        'maintenance.view'=>'View service history and scheduled maintenance',
        'sermons.view'=>'Browse sermons and media links',
        'visitors.delete'=>'Archive visitor records',
        'documents.delete'=>'Archive documents',
    ];

    public const ANALYTICS = [
        'reports.membership'=>'View, print and export aggregate membership reports within the selected scope',
        'reports.attendance'=>'View, print and export aggregate event attendance reports within the selected scope',
        'reports.income'=>'View income statement',
        'reports.variance'=>'View budget vs actual',
        'reports.spending'=>'View expense summary',
        'reports.giving'=>'View contribution summary',
        'reports.balance'=>'View balance sheet',
    ];

    public const FINANCE = [
        'budgets.view'=>'Browse budgets, items and decisions',
        'budgets.create'=>'Create draft budgets',
        'budgets.edit'=>'Edit draft budgets and their line items',
        'budgets.submit'=>'Submit budgets for review',
        'budgets.approve'=>'Approve or reject submitted budgets',
        'expenses.edit'=>'Edit pending expenses',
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
            'communications','templates'=>'Communications',
            'documents','assets','maintenance','sermons'=>'Resources',
            'reports'=>'Dashboard & Reports',
            default=>null,
        };
    }

    public static function description(string $key): string
    {
        return self::OPERATIONS[$key] ?? self::ANALYTICS[$key] ?? self::FINANCE[$key] ?? self::SETTINGS[$key] ?? match ($key) {
            'reports.dashboard'=>'Access the Super Admin dashboard',
            'roles.view'=>'Browse roles and permission assignments',
            'roles.grant'=>'Change the permissions granted to a role',
            'roles.assign'=>'Assign roles to system users',
            'users.reset'=>'Reset account passwords',
            'documents.override'=>'Access private documents within the current scope',
            'pledges.pay'=>'Record a pledge payment',
            'budgets.add'=>'Add a budget item',
            'budgets.remove'=>'Remove a budget item',
            'expenses.remove'=>'Remove expense proof',
            'expenses.upload'=>'Upload expense proof',
            'families.relationship'=>'Change family relationships',
            'visitors.follow'=>'Record visitor follow-up',
            'audit.view'=>'Browse system-wide audit history',
            'finances.view'=>'View financial records',
            'settings.edit'=>'Update general settings',
            default=>ucfirst(str_replace('_',' ',explode('.',$key)[1] ?? 'view')).' '.str_replace('_',' ',explode('.',$key)[0]),
        };
    }
}
