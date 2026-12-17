<?php

/**
 * Pledge Management Service
 *
 * Orchestrates pledge lifecycles and delegates data operations to PledgeRepository.
 *
 * @package  AliveChMS\Core
 * @version  2.1.0
 */

declare(strict_types=1);

namespace AliveChMS\Core\Financial;

use AliveChMS\Core\Financial\PledgeRepository;
use AliveChMS\Core\System\Helpers;
use AliveChMS\Core\System\ResponseHelper;
use AliveChMS\Core\Identity\Auth;
use Exception;

class Pledge
{
   private const STATUS_ACTIVE     = 'Active';
   private const STATUS_FULFILLED  = 'Fulfilled';
   private const STATUS_CANCELLED  = 'Cancelled';

   /**
    * Get pledge statistics
    */
   public static function getStats(?int $fiscalYearId = null): array
   {
      $repo = new PledgeRepository();
      $stats = $repo->getStats($fiscalYearId);

      return [
         'total_amount' => (float) $stats['total']['total'],
         'total_count' => (int) $stats['total']['count'],
         'active_amount' => (float) $stats['active']['total'],
         'fulfilled_amount' => (float) $stats['fulfilled']['total'],
         'payments_total' => (float) $stats['payments']['total'],
         'outstanding_amount' => (float) $stats['outstanding']
      ];
   }

   /**
    * Create a new pledge
    */
   public static function create(array $data): array
   {
      return FinanceWorkflow::run(fn($service) => $service->pledge(0,$data));
   }

   /**
    * Record payment against a pledge
    */
   public static function recordPayment(int $pledgeId, array $data): array
   {
      return FinanceWorkflow::run(fn($service) => $service->payment($pledgeId,$data));
   }

   public static function get(int $pledgeId): array
   {
      $repo = new PledgeRepository();
      $pledge = $repo->findById($pledgeId);
      if (!$pledge)
         ResponseHelper::error('Pledge not found', 404);

      $pledge['payments'] = $repo->getPayments($pledgeId);
      $pledge['total_paid'] = $repo->getTotalPaid($pledgeId);
      $pledge['balance'] = (float) $pledge['PledgeAmount'] - $pledge['total_paid'];

      return $pledge;
   }

   public static function getAll(int $page = 1, int $limit = 10, array $filters = []): array
   {
      $repo = new PledgeRepository();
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

   public static function update(int $pledgeId, array $data): array
   {
      if ($pledgeId<1) ResponseHelper::error('Select a pledge.',422);
      return FinanceWorkflow::run(fn($service) => $service->pledge($pledgeId,$data));
   }

   public static function delete(int $pledgeId): array
   {
      $repo = new PledgeRepository();
      $pledge = $repo->findById($pledgeId);
      if (!$pledge)
         ResponseHelper::error('Pledge not found', 404);

      $repo->update($pledgeId, [
         'Deleted' => 1,
         'DeletedBy' => Auth::getCurrentUserId(),
         'DeletedAt' => date('Y-m-d H:i:s')
      ]);

      return ['status' => 'success', 'message' => 'Pledge deleted'];
   }

   public static function getPayments(int $pledgeId): array
   {
      $repo = new PledgeRepository();
      return $repo->getPayments($pledgeId);
   }

   public static function getPayment(int $paymentId): array
   {
      $repo = new PledgeRepository();
      return $repo->getPayment($paymentId);
   }

   public static function updatePayment(int $paymentId, array $data): array
   {
      $repo = new PledgeRepository();
      $payment = $repo->getPayment($paymentId);
      if (!$payment)
         ResponseHelper::error('Payment not found', 404);

      $repo->updatePayment($paymentId, [
         'PaymentAmount' => (float) $data['amount'],
         'PaymentDate' => $data['payment_date'],
         'UpdatedBy' => Auth::getCurrentUserId(),
         'UpdatedAt' => date('Y-m-d H:i:s')
      ]);

      return ['status' => 'success', 'message' => 'Payment updated'];
   }

   public static function deletePayment(int $paymentId): array
   {
      $repo = new PledgeRepository();
      $payment = $repo->getPayment($paymentId);
      if (!$payment)
         ResponseHelper::error('Payment not found', 404);

      $repo->updatePayment($paymentId, [
         'Deleted' => 1,
         'DeletedBy' => Auth::getCurrentUserId(),
         'DeletedAt' => date('Y-m-d H:i:s')
      ]);

      return ['status' => 'success', 'message' => 'Payment deleted'];
   }
}
