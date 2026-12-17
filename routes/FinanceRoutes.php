<?php

/** Whole fiscal year reports. The balance-sheet endpoint is an operating summary only. */

declare(strict_types=1);

require_once __DIR__ . "/../vendor/autoload.php";

use AliveChMS\Core\Financial\FinanceOptions;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\Financial\Finance;
use AliveChMS\Core\System\ResponseHelper;

class FinanceRoutes extends BaseRoute
{
   public static function handle(): void
   {
      // Get route variables from global scope
      global $method, $path, $pathParts;
      self::disableCache();
      $reports=[
          'income-statement'=>'reports.income',
          'budget-vs-actual'=>'reports.variance',
          'expense-summary'=>'reports.spending',
          'contribution-summary'=>'reports.giving',
          'balance-sheet'=>'reports.balance',
      ];
      if ($method==='GET' && ($pathParts[1] ?? '')==='options') {
         self::authenticate();
         if (!array_intersect($reports,\AliveChMS\Core\Identity\RBAC::getUserPermissions(\AliveChMS\Core\Identity\Auth::getCurrentMemberId())))
            ResponseHelper::forbidden('Financial report permission required.');
         ResponseHelper::success(FinanceOptions::get('finance'));
      }

      self::rateLimit(maxAttempts: 60, windowSeconds: 60);
      self::authenticate();
      self::authorize($reports[$pathParts[1] ?? ''] ?? ResponseHelper::notFound());

      // Extract common parameters
      $fiscalYearId = $pathParts[2] ?? null;
      $dateFrom     = $_GET['date_from'] ?? null;
      $dateTo       = $_GET['date_to'] ?? null;

      // Validate Fiscal Year ID presence and format
      if (!$fiscalYearId || !ctype_digit((string)$fiscalYearId) || !in_array((int)$fiscalYearId,array_column(FinanceOptions::get('finance')['years'],'FiscalYearID'))) {
         ResponseHelper::error('Fiscal Year ID is required in URL (e.g., /finance/income-statement/5)', 400);
      }

      match (true) {
         // INCOME STATEMENT
         // Example: GET /finance/income-statement/5?date_from=2025-01-01&date_to=2025-06-30
         $method === 'GET' && ($pathParts[1] ?? '') === 'income-statement' => (function () use ($fiscalYearId, $dateFrom, $dateTo) {
               $report = Finance::getIncomeStatement((int) $fiscalYearId);
            ResponseHelper::success($report);
         })(),

         // BUDGET VS ACTUAL COMPARISON
         // Shows variance per category – critical for financial oversight
         $method === 'GET' && ($pathParts[1] ?? '') === 'budget-vs-actual' => (function () use ($fiscalYearId, $dateFrom, $dateTo) {
               $report = Finance::getBudgetVsActual((int) $fiscalYearId);
            ResponseHelper::success($report);
         })(),

         // EXPENSE SUMMARY BY CATEGORY
         // Top-down view of where money is going – includes transaction count
         $method === 'GET' && ($pathParts[1] ?? '') === 'expense-summary' => (function () use ($fiscalYearId, $dateFrom, $dateTo) {
               $report = Finance::getExpenseSummary((int) $fiscalYearId);
            ResponseHelper::success($report);
         })(),

         // CONTRIBUTION SUMMARY BY TYPE
         // Breaks down giving by tithe, offering, building fund, etc.
         $method === 'GET' && ($pathParts[1] ?? '') === 'contribution-summary' => (function () use ($fiscalYearId, $dateFrom, $dateTo) {
               $report = Finance::getContributionSummary((int) $fiscalYearId);
            ResponseHelper::success($report);
         })(),

         // SIMPLE BALANCE SHEET
         // Cash-in-hand model: total income minus approved expenses
         $method === 'GET' && ($pathParts[1] ?? '') === 'balance-sheet' => (function () use ($fiscalYearId, $dateFrom, $dateTo) {
               $report = Finance::getBalanceSheet((int) $fiscalYearId);
            ResponseHelper::success($report);
         })(),

         // FALLBACK
         default => ResponseHelper::notFound('Finance report endpoint not found'),
      };
   }
}

// Dispatch
FinanceRoutes::handle();
