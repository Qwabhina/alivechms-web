<?php

/**
 * Membership Type Management
 *
 * Orchestrates membership categories and delegates to LookupRepository.
 *
 * @package  AliveChMS\Core
 * @version  2.0.0
 */

declare(strict_types=1);

namespace AliveChMS\Core\People;

use AliveChMS\Core\System\LookupRepository;
use AliveChMS\Core\System\Helpers;
use AliveChMS\Core\System\ResponseHelper;

class MembershipType
{
   public static function getAll(int $page = 1, int $limit = 0, array $filters = []): array
   {
      $repo = new LookupRepository('membership_type', 'MshipTypeID');
      $types = $repo->getAll();
      $name = trim($filters['name'] ?? '');
      if ($name !== '') {
         $types = array_values(array_filter($types,
            static fn(array $type) => stripos($type['MshipTypeName'], $name) !== false
         ));
      }
      usort($types, static fn($a, $b) => $a['MshipTypeID'] <=> $b['MshipTypeID']);
      return [
         'data' => $limit > 0 ? array_slice($types, ($page - 1) * $limit, $limit) : $types,
         'pagination' => ['total' => count($types)]
      ];
   }

   public static function create(array $data): array
   {
      $repo = new LookupRepository('membership_type', 'MshipTypeID');
      $data['name'] ??= $data['type_name'] ?? null;
      Helpers::validateInput($data, ['name' => 'required|max:100']);

      $id = $repo->create([
         'MshipTypeName' => trim($data['name']),
         'MshipTypeDescription' => $data['description'] ?? null,
         'IsActive' => 1
      ]);

      return ['status' => 'success', 'type_id' => $id];
   }

   public static function update(int $id, array $data): array
   {
      $repo = new LookupRepository('membership_type', 'MshipTypeID');
      $data['name'] ??= $data['type_name'] ?? null;
      Helpers::validateInput($data, ['name' => 'required|max:100']);

      $repo->update($id, [
         'MshipTypeName' => trim($data['name']),
         'MshipTypeDescription' => $data['description'] ?? null,
         'IsActive' => 1
      ]);

      return ['status' => 'success', 'type_id' => $id];
   }

   public static function delete(int $id): array
   {
      $repo = new LookupRepository('membership_type', 'MshipTypeID');
      $repo->delete($id);

      return ['status' => 'success', 'type_id' => $id];
   }

   public static function get(int $id): array
   {
      $repo = new LookupRepository('membership_type', 'MshipTypeID');
      return $repo->findById($id) ?? ResponseHelper::error('Membership type not found', 404);
   }
}
