<?php

/**
 * Event Management Service
 *
 * @package  AliveChMS\Core
 * @version  2.0.0
 */

declare(strict_types=1);

namespace AliveChMS\Core\Operations;

use AliveChMS\Core\Operations\EventRepository;
use AliveChMS\Core\System\Helpers;
use AliveChMS\Core\System\ResponseHelper;
use AliveChMS\Core\Identity\Auth;

class Event
{
   /**
    * Create a new church event
    */
   public static function create(array $data): array
   {
      $repo = new EventRepository();

      $data['title'] ??= $data['event_title'] ?? null;
      $data['description'] ??= $data['event_description'] ?? null;
      $data['branch_id'] ??= Auth::getUserBranchId();
      Helpers::validateInput($data, [
         'title'       => 'required|max:150',
         'event_date'  => 'required|date',
         'branch_id'   => 'required|numeric',
         'description' => 'max:1000|nullable',
         'start_time'  => 'nullable',
         'end_time'    => 'nullable',
         'location'    => 'max:200|nullable'
      ]);

      $branchId = (int)$data['branch_id'];

      // Combine Date and Time for Schema
      $startDateTime = $data['event_date'] . ' ' . (!empty($data['start_time']) ? $data['start_time'] : '00:00:00');
      $endDateTime = !empty($data['end_time']) ? $data['event_date'] . ' ' . $data['end_time'] : null;

      $eventId = $repo->create([
         'EventName' => $data['title'],
         'EventDescription' => $data['description'] ?? null,
         'EventDateTime' => $startDateTime,
         'EndDateTime' => $endDateTime,
         'Location'         => $data['location'] ?? null,
         'MaxAttendees'     => $data['max_attendees'] ?? null,
         'BranchID'         => $branchId,
         'CreatedBy'        => Auth::getCurrentMemberId(),
         'CreatedAt'        => date('Y-m-d H:i:s')
      ]);

      return ['status' => 'success', 'event_id' => $eventId];
   }

   public static function update(int $eventId, array $data): array
   {
      $repo = new EventRepository();
      $event = $repo->findById($eventId);

      if (!$event)
         ResponseHelper::error('Event not found', 404);

      $data['title'] ??= $data['event_title'] ?? null;
      $data['description'] ??= $data['event_description'] ?? null;
      $update = [];
      if (!empty($data['title']))
         $update['EventName'] = $data['title'];
      if (isset($data['description']))  $update['EventDescription'] = $data['description'];

      if (array_key_exists('location', $data)) $update['Location'] = $data['location'];
      if (array_key_exists('max_attendees', $data)) $update['MaxAttendees'] = $data['max_attendees'];

      $date = $data['event_date'] ?? $event['EventDate'];
      if (isset($data['event_date']) || isset($data['start_time'])) {
         $time = $data['start_time'] ?? $event['StartTime'];
         $update['EventDateTime'] = $date . ' ' . ($time ?: '00:00:00');
      }
      if (array_key_exists('end_time', $data)) {
         $update['EndDateTime'] = empty($data['end_time']) ? null : $date . ' ' . $data['end_time'];
      } elseif (isset($data['event_date']) && $event['EndDateTime']) {
         $shift = (new \DateTimeImmutable($event['EventDate']))->diff(new \DateTimeImmutable($date));
         $update['EndDateTime'] = (new \DateTimeImmutable($event['EndDateTime']))->add($shift)->format('Y-m-d H:i:s');
      }

      if (!empty($update)) {
         $update['UpdatedAt'] = date('Y-m-d H:i:s');
         $repo->update($eventId, $update);
      }

      return ['status' => 'success'];
   }

   public static function delete(int $eventId): array
   {
      $repo = new EventRepository();
      $event = $repo->findById($eventId);

      if (!$event)
         ResponseHelper::error('Event not found', 404);
      if ($repo->hasAttendance($eventId)) {
         ResponseHelper::error('Cannot delete event with recorded attendance', 400);
      }

      $repo->update($eventId, [
         'Deleted' => 1,
         'DeletedAt' => date('Y-m-d H:i:s')
      ]);

      return ['status' => 'success'];
   }

   /**
    * Attendance
    */
   public static function recordAttendance(int $eventId, int $memberId, string $status = 'Present'): array
   {
      $repo = new EventRepository();
      if (!$repo->findById($eventId)) ResponseHelper::error('Event not found', 404);
      $repo->recordAttendance([
         'EventID' => $eventId,
         'MbrID' => $memberId,
         'CheckInTime' => date('Y-m-d H:i:s'),
         'Status' => $status
      ]);

      return ['status' => 'success'];
   }

   public static function get(int $eventId): array
   {
      $repo = new EventRepository();
      $event = $repo->findById($eventId);
      if (!$event)
         ResponseHelper::error('Event not found', 404);
      $event['totalAttendees']=(int)$repo->getAttendanceStats($eventId)[0]['total'];
      return $event;
   }

   public static function getAll(int $page = 1, int $limit = 10, array $filters = []): array
   {
      $repo = new EventRepository();
      $offset = ($page - 1) * $limit;
      $columns = ['EventTitle'=>'e.EventName', 'EventName'=>'e.EventName', 'EventDate'=>'e.EventDateTime',
                  'Location'=>'e.Location', 'BranchName'=>'b.BranchName'];
      $column = $columns[$filters['sort_by'] ?? 'EventDate'] ?? 'e.EventDateTime';
      $direction = strtoupper($filters['sort_dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
      $result = $repo->findAll($limit, $offset, $filters, [$column => $direction]);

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

   public static function recordBulkAttendance(int $eventId, array $memberIds): array
   {
      $repo = new EventRepository();
      if (!$repo->findById($eventId)) ResponseHelper::error('Event not found', 404);
      foreach ($memberIds as $memberId) {
         if (!filter_var($memberId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) {
            ResponseHelper::error('Expected a list of member IDs', 422);
         }
      }
      foreach ($memberIds as $memberId) {
         $repo->recordAttendance([
            'EventID' => $eventId,
            'MbrID' => $memberId,
            'CheckInTime' => date('Y-m-d H:i:s')
         ]);
      }
      return ['status' => 'success'];
   }
}
