<?php

declare(strict_types=1);

namespace AliveChMS\Core\Operations;

use AliveChMS\Core\System\ORM;

/**
 * Communication Repository
 * 
 * Handles database operations for system communications and delivery tracking.
 */
class CommunicationRepository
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
        $result = $this->orm->insert('communication', $data);
        return (int)$result['id'];
    }

    public function update(int $id, array $data): int
    {
        return $this->orm->update('communication', $data, ['CommID' => $id]);
    }

    public function findById(int $id): ?array
    {
        $res = $this->orm->getWhere('communication', ['CommID' => $id]);
        return $res[0] ?? null;
    }

    public function createDelivery(array $data): void
    {
        $this->orm->insert('communication_delivery', $data);
    }

    public function updateDelivery(int $commId, int $memberId, array $data): int
    {
        if (!$this->orm->runQuery("SELECT 1 FROM communication_delivery WHERE CommID=:c AND MbrID=:m AND Status!='Simulated'",
            [':c'=>$commId,':m'=>$memberId])) return 0;
        return $this->orm->update('communication_delivery', $data, ['CommID' => $commId, 'MbrID' => $memberId]);
    }

    public function getDeliveriesForUser(int $userId, int $limit, int $offset): array
    {
        $notifications = $this->orm->selectWithJoin(
            baseTable: 'communication_delivery cd',
            joins: [['table' => 'communication c', 'on' => 'cd.CommID = c.CommID']],
            fields: [
                'c.CommID',
                'c.Title',
                'c.Message',
                'c.ChannelID',
                'c.CreatedAt',
                'cd.Status',
                'cd.DeliveredAt'
            ],
            conditions: ['cd.MbrID' => ':user_id','cd.Status !=' => ':simulation'],
            params: [':user_id' => $userId,':simulation'=>'Simulated'],
            orderBy: ['c.CreatedAt' => 'DESC'],
            limit: $limit,
            offset: $offset
        );

        $total = $this->orm->runQuery(
            "SELECT COUNT(*) AS total FROM communication_delivery WHERE MbrID = :uid AND Status!='Simulated'",
            [':uid' => $userId]
        )[0]['total'];

        return [
            'data' => $notifications,
            'total' => (int)$total
        ];
    }

    public function pendingStatusId(): int
    {
        $rows = $this->orm->getWhere('communication_status', ['StatusName' => 'Pending']);
        if (!$rows) throw new \RuntimeException('Missing pending communication status');
        return (int)$rows[0]['StatusID'];
    }

    public function channelId(string $channel): int
    {
        $row = $this->orm->runQuery(
            "SELECT ChannelID FROM communication_channel
             WHERE REPLACE(ChannelName, '-', '') = :channel AND IsActive = 1",
            [':channel' => $channel]
        );
        if (!$row) throw new \RuntimeException('Communication channel unavailable');
        return (int)$row[0]['ChannelID'];
    }

    public function pendingDeliveries(): array
    {
        return $this->orm->runQuery(
            "SELECT cd.DeliveryID, REPLACE(ch.ChannelName, '-', '') AS Channel,
                    cd.MbrID, c.Title, c.Message, m.MbrEmailAddress,
                    (SELECT p.PhoneNumber FROM member_phone p WHERE p.MbrID = m.MbrID
                     AND p.IsPrimary = 1 ORDER BY p.PhoneID LIMIT 1) AS MbrPhoneNumber
             FROM communication_delivery cd
             JOIN communication c ON cd.CommID = c.CommID
             JOIN communication_channel ch ON ch.ChannelID = COALESCE(cd.ChannelID, c.ChannelID)
             JOIN churchmember m ON cd.MbrID = m.MbrID
             WHERE cd.Status = 'Pending' AND ch.IsActive = 1 AND m.Deleted = 0
               AND (c.ScheduledFor IS NULL OR c.ScheduledFor <= NOW())
             ORDER BY cd.DeliveryID LIMIT 200"
        );
    }

    public function getGroupMembers(int $groupId): array
    {
        return $this->orm->runQuery(
            "SELECT DISTINCT gm.MbrID FROM group_member gm
             JOIN churchmember m ON m.MbrID = gm.MbrID AND m.Deleted = 0
             JOIN church_group g ON g.GroupID = gm.GroupID AND g.Deleted = 0 AND g.IsActive = 1
             WHERE gm.GroupID = :gid AND gm.IsActive = 1 AND gm.LeftAt IS NULL",
            [':gid' => $groupId]
        );
    }
}
