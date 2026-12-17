<?php
declare(strict_types=1);

namespace AliveChMS\Core\Identity;

use DomainException;
use PDO;

/** Shared transaction and audit boundary for administrative changes. */
abstract class Administration
{
    public function __construct(protected PDO $db, protected int $actor, protected int $member) {}

    protected function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    protected function ids(mixed $values): array
    {
        if (!is_array($values) || !array_is_list($values)) throw new DomainException('Expected a list of IDs.');
        foreach ($values as $value) {
            if (!is_int($value) || $value < 1) throw new DomainException('Invalid ID.');
        }
        return array_values(array_unique($values));
    }

    protected function assertDelegable(array $permissionIds): void
    {
        if (!$permissionIds) return;
        if (BranchAccess::branch()!==null) {
            $held=array_flip(BranchAccess::permissions($this->member));
            foreach ($this->rows('SELECT PermissionID,PermissionName FROM permission WHERE IsActive=1') as $p) {
                if (in_array($p['PermissionID'],$permissionIds) && !isset($held[$p['PermissionName']]))
                    throw new DomainException('You cannot manage permissions outside this branch.');
            }
            return;
        }
        $held = array_column($this->rows('SELECT PermissionID FROM v_member_permissions WHERE MbrID=?',[$this->member]),'PermissionID');
        if (array_diff($permissionIds,$held)) {
            throw new DomainException('You cannot manage permissions outside your own access.');
        }
    }

    protected function roleGrants(int $role): array
    {
        return array_column($this->rows('SELECT PermissionID FROM role_permission JOIN permission USING(PermissionID)
            WHERE RoleID=? AND IsActive=1 ORDER BY PermissionID',[$role]),'PermissionID');
    }

    protected function log(string $action, string $type, int $id, array $details = []): void
    {
        $this->rows('INSERT INTO audit_log (user_id,action,entity_type,entity_id,changes,ip_address,BranchID) VALUES (?,?,?,?,?,?,?)',
            [$this->actor,$action,$type,$id,$details ? json_encode($details, JSON_THROW_ON_ERROR) : null,$_SERVER['REMOTE_ADDR'] ?? null,BranchAccess::branch()]);
    }

    public function atomic(callable $change): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $change();
            $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
