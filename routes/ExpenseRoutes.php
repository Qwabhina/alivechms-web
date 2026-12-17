<?php

/**
 * Expense API Routes – v2.0
 *
 * Full expense lifecycle with approval workflow:
 * - Create expense request (FiscalYearID optional)
 * - Update pending expense
 * - Soft delete expense with audit trail
 * - View single expense
 * - Paginated listing with powerful filtering
 * - Review (approve/reject)
 * - Cancel pending expense
 * - Upload/delete proof files
 *
 * Refactored for optimized schema v2.0:
 * - FiscalYearID is optional
 * - Enhanced audit trail
 * - Updated permission names
 *
 * All operations strictly permission-controlled.
 *
 * @package  AliveChMS\Routes
 * @version  2.0.0
 * @author   Benjamin Ebo Yankson
 * @since    2026-January
 */

declare(strict_types=1);

require_once __DIR__ . "/../vendor/autoload.php";

use AliveChMS\Core\Financial\Expense;
use AliveChMS\Core\Financial\FinanceOptions;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\ORM;
use AliveChMS\Core\System\ResponseHelper;

class ExpenseRoutes extends BaseRoute
{
   public static function handle(): void
   {
      // Get route variables from global scope
      global $method, $path, $pathParts;
      self::disableCache();
      if ($method==='GET' && ($pathParts[1] ?? '')==='options') {
         self::authenticate();
         self::authorize(($_GET['mode'] ?? '')==='create'?'expenses.create':'expenses.view');
         ResponseHelper::success(FinanceOptions::get('expense'));
      }

      self::rateLimit(maxAttempts: 60, windowSeconds: 60);

      match (true) {
         // CREATE EXPENSE REQUEST
         $method === 'POST' && $path === 'expense/create' => (function () {
            self::authenticate();
            self::authorize('expenses.create');

            $payload = self::getPayload();

            $result = Expense::create($payload);
            ResponseHelper::created($result, 'Expense created');
         })(),

         // UPDATE EXPENSE
         $method === 'PUT' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'update' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.edit');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');
            $payload = self::getPayload();

            $result = Expense::update($expenseId, $payload);
            ResponseHelper::success($result, 'Expense updated');
         })(),

         // SOFT DELETE EXPENSE
         $method === 'DELETE' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'delete' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.delete');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');

            $result = Expense::delete($expenseId);
            ResponseHelper::success($result, 'Expense deleted');
         })(),

         // VIEW SINGLE EXPENSE
         $method === 'GET' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'view' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.view');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');

            $expense = Expense::get($expenseId);
            ResponseHelper::success($expense);
         })(),

         // LIST ALL EXPENSES (Paginated + Filtered)
         $method === 'GET' && $path === 'expense/all' => (function () {
            self::authenticate();
            self::authorize('expenses.view');

            [$page, $limit] = self::getPagination(10, 100);

            $filters = self::getFilters([
               'fiscal_year_id',
               'branch_id',
               'category_id',
               'status',
               'start_date',
               'end_date',
               'search'
            ]);

            // Validate fiscal year if provided
            if (!empty($filters['fiscal_year_id'])) {
               $orm = new ORM();
               $fiscalYear = $orm->getWhere('fiscal_year', [
                  'FiscalYearID' => $filters['fiscal_year_id']
               ]);

               if (empty($fiscalYear)) {
                  ResponseHelper::error('Invalid fiscal year', 400);
               }
            }

            // Get sorting parameters with allowed columns
            [$sortBy, $sortDir] = self::getSorting(
               'ExpenseDate',
               'DESC',
               ['ExpenseTitle', 'ExpenseAmount', 'ExpenseDate', 'CategoryName', 'BranchName', 'ExpenseStatus']
            );
            $filters['sort_by'] = $sortBy;
            $filters['sort_dir'] = $sortDir;

            $result = Expense::getAll($page, $limit, $filters);

            // Validate page number
            $totalPages = ceil($result['pagination']['total'] / $limit);
            if ($page > $totalPages && $totalPages > 0) {
               ResponseHelper::error("Page $page exceeds total pages ($totalPages)", 400);
            }

            ResponseHelper::paginated($result['data'], $result['pagination']['total'], $page, $limit);
         })(),

         // GET EXPENSE STATISTICS
         $method === 'GET' && $path === 'expense/stats' => (function () {
            self::authenticate();
            self::authorize('expenses.view');

            $fiscalYearId = !empty($_GET['fiscal_year_id']) ? (int)$_GET['fiscal_year_id'] : null;

            // Validate fiscal year if provided
            if ($fiscalYearId !== null) {
               $orm = new ORM();
               $fiscalYear = $orm->getWhere('fiscal_year', [
                  'FiscalYearID' => $fiscalYearId
               ]);

               if (empty($fiscalYear)) {
                  ResponseHelper::error('Invalid fiscal year', 400);
               }
            }

            $result = Expense::getStats($fiscalYearId);
            ResponseHelper::success($result);
         })(),

         // REVIEW EXPENSE (Approve/Reject)
         $method === 'POST' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'review' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.approve');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');

            $payload = self::getPayload([
               'action' => 'required|in:approve,reject',
               'remarks' => 'nullable|max:500'
            ]);

            $result = Expense::review(
               $expenseId,
               $payload['action'],
               $payload['remarks'] ?? null
            );
            ResponseHelper::success($result, 'Expense reviewed');
         })(),

         // CANCEL PENDING EXPENSE
         $method === 'POST' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'cancel' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.cancel');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');

            $payload = self::getPayload([
               'reason' => 'required|max:500'
            ]);

            $result = Expense::cancel($expenseId, $payload['reason']);
            ResponseHelper::success($result, 'Expense cancelled');
         })(),

         // UPLOAD PROOF FILE
         $method === 'POST' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'upload-proof' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.upload');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');

            if (empty($_FILES['proof'])) {
               ResponseHelper::error('No file uploaded', 400);
            }

            $result = Expense::uploadProof($expenseId, $_FILES['proof']);
            ResponseHelper::success($result, 'Proof file uploaded');
         })(),

         // DELETE PROOF FILE
         $method === 'DELETE' && $pathParts[0] === 'expense' && ($pathParts[1] ?? '') === 'delete-proof' && isset($pathParts[2]) => (function () use ($pathParts) {
            self::authenticate();
            self::authorize('expenses.remove');

            $expenseId = self::getIdFromPath($pathParts, 2, 'Expense ID');

            $result = Expense::deleteProof($expenseId);
            ResponseHelper::success($result, 'Proof file deleted');
         })(),

         // FALLBACK
         default => ResponseHelper::notFound('Expense endpoint not found'),
      };
   }
}

// Dispatch
ExpenseRoutes::handle();
