<?php

/**
 * Audit Log API Routes
 *
 * Provides read-only access to audit logs for compliance and security monitoring.
 *
 * Features:
 * - Search audit logs with filters
 * - View entity-specific logs
 * - View user activity logs
 * - Export audit logs
 *
 * All operations require appropriate permissions.
 *
 * @package  AliveChMS\Routes
 * @version  1.0.0
 * @author   Benjamin Ebo Yankson
 * @since    2026-January
 */

declare(strict_types=1);

require_once __DIR__ . "/../vendor/autoload.php";

use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\ResponseHelper;
use AliveChMS\Core\System\AuditLog;

class AuditRoutes extends BaseRoute
{
   public static function handle(): void
   {
      // Get route variables from global scope
      global $method, $path, $pathParts;

      self::rateLimit(maxAttempts: 100, windowSeconds: 60);

      match (true) {
         // SEARCH AUDIT LOGS
         $method === 'GET' && $path === 'audit/search' => (function () {
            self::authenticate();
            self::authorize('audit.view');

            [$page, $limit] = self::getPagination(50, 100);

            $filters = self::getFilters([
               'user_id',
               'action',
               'entity_type',
               'entity_id',
               'start_date',
               'end_date'
            ]);

            foreach (['user_id','entity_id'] as $field) {
               if (isset($filters[$field]) && !preg_match('/^[1-9][0-9]*$/D',(string)$filters[$field])) {
                  ResponseHelper::error('Account and entity IDs must be positive numbers.');
               }
            }
            foreach (['start_date'=>'date_from','end_date'=>'date_to'] as $key=>$field) {
               if (isset($filters[$key])) {
                  $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
                  if (!$date || $date->format('Y-m-d') !== $filters[$key]) ResponseHelper::error('Invalid date.');
                  $filters[$field] = $filters[$key];
               }
            }
            if (isset($filters['date_from'],$filters['date_to']) && $filters['date_from'] > $filters['date_to']) {
               ResponseHelper::error('Start date must precede end date.');
            }
            $result = AuditLog::search($filters, $page, $limit);
            ResponseHelper::paginated($result['data'], $result['total'], $page, $limit);
         })(),

         // GET ENTITY LOGS
         $method === 'GET' && $pathParts[0] === 'audit' && ($pathParts[1] ?? '') === 'entity' && isset($pathParts[2]) && isset($pathParts[3]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('audit.view');

            $entityType = $pathParts[2];
            $entityId = self::getIdFromPath($pathParts, 3, 'Entity ID');
            $limit = isset($_GET['limit']) ? max(1,min((int)$_GET['limit'], 100)) : 50;

            $logs = AuditLog::getEntityLogs($entityType, $entityId, $limit);
            ResponseHelper::success(['data' => $logs]);
         })(),

         // GET USER ACTIVITY
         $method === 'GET' && $pathParts[0] === 'audit' && ($pathParts[1] ?? '') === 'user' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('audit.view');

            $userId = self::getIdFromPath($pathParts, 2, 'User ID');
            $limit = isset($_GET['limit']) ? max(1,min((int)$_GET['limit'], 100)) : 100;

            $logs = AuditLog::getUserActivity($userId, $limit);
            ResponseHelper::success(['data' => $logs]);
         })(),

         // FALLBACK
         default => ResponseHelper::notFound('Audit endpoint not found'),
      };
   }
}

// Dispatch
AuditRoutes::handle();
