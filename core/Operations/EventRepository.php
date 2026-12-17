<?php

declare(strict_types=1);

namespace AliveChMS\Core\Operations;

use AliveChMS\Core\System\ORM;

/**
 * Event Repository
 * 
 * Handles database operations for church events and attendance.
 */
class EventRepository
{
   private ORM $orm;

   public function __construct()
   {
      $this->orm = new ORM();
   }

   public function beginTransaction(): void
   {
      $this->orm->beginTransaction();
   }

   public function commit(): void
   {
      $this->orm->commit();
   }

   public function rollBack(): void
   {
      $this->orm->rollBack();
   }

   public function create(array $data): int
   {
      $result = $this->orm->insert('church_event', $data);
      return (int) $result['id'];
   }

   public function update(int $id, array $data): int
   {
      return $this->orm->update('church_event', $data, ['EventID' => $id]);
   }

   public function findById(int $id): ?array
   {
      $result = $this->orm->selectWithJoin(
         baseTable: 'church_event e',
         joins: [
            ['table' => 'branch b', 'on' => 'e.BranchID = b.BranchID', 'type' => 'LEFT'],
            ['table' => 'churchmember c', 'on' => 'e.CreatedBy = c.MbrID', 'type' => 'LEFT']
         ],
         fields: [
            'e.*',
            'DATE(e.EventDateTime) AS EventDate',
            'TIME(e.EventDateTime) AS StartTime',
            'TIME(e.EndDateTime) AS EndTime',
            'b.BranchName',
            'c.MbrFirstName AS CreatorFirstName',
            'c.MbrFamilyName AS CreatorFamilyName'
         ],
         conditions: ['e.EventID' => ':id', 'e.Deleted' => 0],
         params: [':id' => $id]
      );

      return $result[0] ?? null;
   }

   public function findAll(int $limit, int $offset, array $filters = [], array $orderBy = ['e.EventDateTime' => 'DESC']): array
   {
      $conditions = ['e.Deleted' => 0];
      $params = [];

      if (!empty($filters['branch_id'])) {
         $conditions['e.BranchID'] = ':branch';
         $params[':branch'] = (int) $filters['branch_id'];
      }
      if (!empty($filters['start_date'])) {
         $conditions['e.EventDateTime >='] = ':start';
         $params[':start'] = $filters['start_date'];
      }
      if (!empty($filters['end_date'])) {
         $end = $filters['end_date'];
         if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $end)) {
            $end .= ' 23:59:59';
         }
         $conditions['e.EventDateTime <='] = ':end';
         $params[':end'] = $end;
      }
      if (trim($filters['search'] ?? '') !== '') {
         $conditions['e.EventName LIKE'] = ':search';
         $params[':search'] = '%' . trim($filters['search']) . '%';
      }

      $joins = [['table' => 'branch b', 'on' => 'e.BranchID = b.BranchID', 'type' => 'LEFT']];
      $orderBy['e.EventID'] = 'ASC';
      $events = $this->orm->selectWithJoin(
         baseTable: 'church_event e',
         joins: $joins,
         fields: [
            'e.EventID',
            'e.EventName',
            'e.BranchID',
            'e.EventDescription',
            'e.MaxAttendees',
            'DATE(e.EventDateTime) AS EventDate',
            'TIME(e.EventDateTime) AS StartTime',
            'TIME(e.EndDateTime) AS EndTime',
            'e.EventDateTime',
            'e.EndDateTime',
            'e.Location',
            'b.BranchName'
         ],
         conditions: $conditions,
         params: $params,
         orderBy: $orderBy,
         limit: $limit,
         offset: $offset
      );

      $total = $this->orm->selectWithJoin(
         baseTable: 'church_event e',
         joins: $joins,
         fields: ['COUNT(*) AS total'],
         conditions: $conditions,
         params: $params
      )[0]['total'];

      return [
         'data' => $events,
         'total' => (int) $total
      ];
   }

   /**
    * Attendance Tracking
    */

   public function recordAttendance(array $data): void
   {
      // The unique (EventID, MbrID) key makes repeated check-ins atomic.
      $this->orm->runQuery(
         'INSERT INTO event_attendance (EventID, MbrID, CheckInTime, Status)
          VALUES (:event, :member, :checkin, :status)
          ON DUPLICATE KEY UPDATE CheckInTime=VALUES(CheckInTime), Status=VALUES(Status)',
         [
            ':event' => $data['EventID'],
            ':member' => $data['MbrID'],
            ':checkin' => ($data['Status'] ?? 'Present') === 'Absent' ? null : ($data['CheckInTime'] ?? date('Y-m-d H:i:s')),
            ':status' => $data['Status'] ?? 'Present'
         ]
      );
   }

   public function getAttendanceStats(int $eventId): array
   {
      return $this->orm->runQuery(
         "SELECT COUNT(*) AS total FROM event_attendance a JOIN churchmember m USING(MbrID) WHERE a.EventID = :id AND a.Status IN ('Present','Late') AND m.Deleted=0",
         [':id' => $eventId]
      );
   }

   public function hasAttendance(int $eventId): bool
   {
      $res = $this->orm->getWhere('event_attendance', ['EventID' => $eventId]);
      return !empty($res);
   }
}
