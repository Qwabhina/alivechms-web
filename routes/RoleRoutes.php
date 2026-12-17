<?php

/**
 * Role & Permission Management API Routes – v1
 *
 * The beating heart of AliveChMS Role-Based Access Control (RBAC):
 *
 * ROLES (e.g., Pastor, Elder, Treasurer, Admin, Member, Guest)
 * • Full lifecycle: create → update → delete (with safety)
 * • Bulk permission assignment (atomic replace-all)
 * • Role-to-member assignment
 * • Rich retrieval with full permission tree
 *
 * PERMISSIONS
 * • Managed via Permission.php (separate file)
 * • Atomic building blocks of authority
 *
 * Business & Spiritual Governance:
 * • Deletion blocked if role assigned to any member
 * • Permission changes are immediate and system-wide
 * • Full audit trail via logs
 * • Designed for stewardship, accountability, and biblical leadership structure
 *
 * Critical for:
 * • Protecting financial data
 * • Safeguarding member privacy
 * • Enforcing leadership hierarchy
 * • Preventing unauthorized access
 *
 * "Let every person be subject to the governing authorities..." — Romans 13:1
 *
 * @package  AliveChMS\Routes
 * @version  1.0.0
 * @author   Benjamin Ebo Yankson
 * @since    2025-November
 */

declare(strict_types=1);

require_once __DIR__ . "/../vendor/autoload.php";

use AliveChMS\Core\Identity\Role;
use AliveChMS\Core\Identity\Auth;
use AliveChMS\Core\Identity\RoleAdministration;
use AliveChMS\Core\Identity\UserAdministration;
use AliveChMS\Core\System\Database;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\ORM;
use AliveChMS\Core\System\ResponseHelper;

class RoleRoutes extends BaseRoute
{
   public static function handle(): void
   {
      // Get route variables from global scope
      global $method, $path, $pathParts;

      self::rateLimit(maxAttempts: 60, windowSeconds: 60);

      self::authenticate();
      self::disableCache();
      if ($method==='GET') self::authorize('roles.view');
      $db = Database::getInstance()->getConnection();
      $admin = new RoleAdministration($db,Auth::getCurrentUserId(),Auth::getCurrentMemberId());
      if ($method === 'GET' && in_array($path,['role/catalog','role/branches','permission/all','permission/matrix'],true)) {
         self::authorize('roles.view');
         ResponseHelper::success(match ($path) {
            'role/catalog' => $admin->catalog(),
            'role/branches' => $db->query('SELECT BranchID id,BranchName name FROM branch WHERE IsActive=1 ORDER BY BranchName')->fetchAll(PDO::FETCH_ASSOC),
            'permission/all' => $admin->permissions(),
            'permission/matrix' => $admin->matrix()
         });
      }
      if ($method !== 'GET') {

         $operation = $method.' '.($pathParts[1] ?? '');
         if (($pathParts[0] ?? '') !== 'role' || !in_array($operation,[
            'POST create','PUT update','DELETE delete','POST permissions','POST assign'
         ],true)) ResponseHelper::notFound();
         self::authorize(match ($operation) {
            'POST create'=>'roles.create', 'PUT update'=>'roles.edit','DELETE delete'=>'roles.delete',
            'POST permissions'=>'roles.grant', 'POST assign'=>'roles.assign'
         });
         $id = $operation === 'POST create' ? 0 : self::getIdFromPath($pathParts,2);
         if ($operation !== 'POST create' && $id < 1) ResponseHelper::error('Positive ID required.');
         $data = $method === 'DELETE' ? [] : self::getPayload();
         if (isset($data['permission_ids']) || isset($data['branch_ids'])) self::authorize('roles.grant');
         try {
            if ($operation === 'POST assign') {
               self::authorize('users.view');
               $users = new UserAdministration($db,Auth::getCurrentUserId(),Auth::getCurrentMemberId());
               $result = $users->atomic(fn() => $users->change('assign-roles',[$id],['role_ids'=>[$data['role_id'] ?? null]]));
            } else {
               if ($operation === 'POST permissions') $data = ['permission_ids'=>$data['permission_ids'] ?? null];
               $result = $admin->atomic(fn() => $admin->save($id,$data,$method === 'DELETE'));
            }
            if ($operation === 'POST create') ResponseHelper::created($result);
            ResponseHelper::success($result);
         } catch (DomainException $e) {
            ResponseHelper::error($e->getMessage(),422);
         }
      }
      match (true) {
         // VIEW SINGLE ROLE (with full permission tree)
         $method === 'GET' && $pathParts[0] === 'role' && ($pathParts[1] ?? '') === 'view' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('roles.view');

            $roleId = self::getIdFromPath($pathParts, 2, 'Role ID');

            $role = Role::get($roleId);
            ResponseHelper::success($role);
         })(),

         // LIST ALL ROLES (with permissions) - Requires authentication
         $method === 'GET' && $path === 'role/all' => (function () {
            self::authenticate();
            // No specific permission required - any authenticated user can see roles for dropdowns

            $result = Role::getAll();
            ResponseHelper::success($result);
         })(),

         // LIST ROLE NAMES ONLY (for dropdowns) - Authenticated
         $method === 'GET' && $path === 'role/names' => (function () {
            self::authenticate();

            $orm = new ORM();
            $roles = $orm->runQuery(
               "SELECT RoleID, RoleName, RoleDescription 
                FROM church_role 
                WHERE IsActive = 1 
                ORDER BY DisplayOrder, RoleName ASC",
               []
            );

            ResponseHelper::success($roles);
         })(),

         default => ResponseHelper::notFound('Role endpoint not found'),
      };
   }
}

// Dispatch
RoleRoutes::handle();
