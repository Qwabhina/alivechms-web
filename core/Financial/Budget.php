<?php

/**
 * Budget Management Service
 *
 * Orchestrates budget workflows and delegates data persistence to BudgetRepository.
 *
 * @package  AliveChMS\Core
 * @version  2.0.0
 */

declare(strict_types=1);

namespace AliveChMS\Core\Financial;

use AliveChMS\Core\Financial\BudgetRepository;
use AliveChMS\Core\System\Helpers;
use AliveChMS\Core\System\ResponseHelper;
use AliveChMS\Core\Identity\Auth;
use Exception;

class Budget
{
   /**
    * Create a new budget with line items
    */
   public static function create(array $data): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('create',0,$data));
   }

   /**
    * Update budget title/description (only in Draft state)
    */
   public static function update(int $budgetId, array $data): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('update',$budgetId,$data));
   }

   /**
    * Submit budget for approval
    */
   public static function submitForApproval(int $budgetId): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('submit',$budgetId));
   }

   /**
    * Review submitted budget
    */
   public static function review(int $budgetId, string $action, ?string $remarks = null): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('review',$budgetId,['action'=>$action,'remarks'=>$remarks]));
   }

   /**
    * Retrieve a single budget with items
    */
   public static function get(int $budgetId): array
   {
      $repo = new BudgetRepository();
      $budget = $repo->findById($budgetId);

      if (!$budget) {
         ResponseHelper::error('Budget not found', 404);
      }

      $budget['items'] = $repo->getItems($budgetId);
      $budget['history']=$repo->history($budgetId);
      return $budget;
   }

   /**
    * Paginated budgets
    */
   public static function getAll(int $page = 1, int $limit = 10, array $filters = []): array
   {
      $repo = new BudgetRepository();
      $offset = ($page - 1) * $limit;
      $result = $repo->findAll($limit, $offset, $filters);

      return [
         'data' => $result['data'],
         'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $result['total'],
            'pages' => (int) ceil($result['total'] / $limit)
         ]
      ];
   }

   /**
    * Add a draft budget line
    */
   public static function addItem(int $budgetId, array $item): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('add',$budgetId,$item));
   }


   public static function deleteItem(int $budgetId, int $itemId): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('delete',$budgetId,[],$itemId));
   }

   public static function updateItem(int $budgetId, int $itemId, array $item): array
   {
      return FinanceWorkflow::run(fn($service) => $service->budget('edit',$budgetId,$item,$itemId));
   }

}
