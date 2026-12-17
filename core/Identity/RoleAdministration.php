<?php
declare(strict_types=1);

namespace AliveChMS\Core\Identity;

use DomainException;

final class RoleAdministration extends Administration
{
    public function permissions(): array
    {
        $rows=$this->rows("SELECT p.PermissionID id,p.PermissionName name,p.PermissionDescription description,
            COALESCE(c.CategoryName,'Other') category FROM permission p
            LEFT JOIN permission_category c USING(CategoryID) WHERE p.IsActive=1 ORDER BY category,name");
        foreach ($rows as &$permission) $permission['reserved']=BranchAccess::reserved($permission['name']);
        return $rows;
    }

    public function catalog(): array
    {
        $roles = $this->rows('SELECT RoleID id,RoleName name,RoleDescription description,
            IsActive is_active,IsSystemRole is_system FROM church_role ORDER BY DisplayOrder,RoleName');
        $extra=[];
        foreach ($this->rows('SELECT RoleID,BranchID FROM role_branch ORDER BY BranchID') as $item)
            $extra[$item['RoleID']][]=(int)$item['BranchID'];
        foreach ($roles as &$role) {
            $role['branch_ids']=$extra[$role['id']] ?? [];
            $role['is_active'] = (bool)$role['is_active'];
            $role['is_system'] = (bool)$role['is_system'];
        }
        return $roles;
    }

    public function matrix(): array
    {
        $map = [];
        foreach ($this->rows('SELECT RoleID,PermissionName FROM role_permission JOIN permission USING(PermissionID) WHERE IsActive=1') as $row) {
            $map[$row['RoleID']][$row['PermissionName']] = true;
        }
        return array_map(fn($role) => ['role'=>$role,'permissions'=>(object)($map[$role['id']] ?? [])], $this->catalog());
    }

    public function save(int $id, array $input, bool $delete = false): array
    {
        if ($id) {
            $role = $this->rows('SELECT * FROM church_role WHERE RoleID=? FOR UPDATE', [$id])[0] ?? null;
            if (!$role || $role['IsSystemRole']) throw new DomainException('System or missing role cannot be modified.');
            if ($this->rows('SELECT 1 FROM member_role WHERE RoleID=? AND MbrID=? AND IsActive=1',[$id,$this->member])) {
                throw new DomainException('You cannot modify your own role.');
            }
            $previous = $this->roleGrants($id);
            $this->assertDelegable($previous);
            if (isset($input['expected_permission_ids'])) {
                $expected = $this->ids($input['expected_permission_ids']);
                sort($expected);
                if ($previous != $expected) throw new DomainException('Permissions changed. Refresh before saving.');
            }
            if ($delete) {
                if ($this->rows('SELECT 1 FROM member_role WHERE RoleID=? LIMIT 1',[$id])) {
                    throw new DomainException('This role has assignments. Deactivate it instead.');
                }
                $this->rows('DELETE FROM church_role WHERE RoleID=?',[$id]);
                $this->log('ROLE_DELETED','Role',$id,['name'=>$role['RoleName']]);
                return ['role_id'=>$id];
            }
        }
        $name = trim($input['name'] ?? $role['RoleName'] ?? '');
        $description = trim($input['description'] ?? $role['RoleDescription'] ?? '');
        $active = $input['is_active'] ?? (bool)($role['IsActive'] ?? true);
        if (!$name || mb_strlen($name)>100 || mb_strlen($description)>500 || !is_bool($active)) {
            throw new DomainException('Invalid role name, description or status.');
        }
        if ($this->rows('SELECT 1 FROM church_role WHERE RoleName=? AND RoleID<>?',[$name,$id])) {
            throw new DomainException('Role name already exists.');
        }
        $action = $id ? 'ROLE_UPDATED' : 'ROLE_CREATED';
        if ($id) {
            $this->rows('UPDATE church_role SET RoleName=?,RoleDescription=?,IsActive=? WHERE RoleID=?',[$name,$description,(int)$active,$id]);
        } else {
            $this->rows('INSERT INTO church_role(RoleName,RoleDescription,IsActive) VALUES(?,?,?)',[$name,$description,(int)$active]);
            $id = (int)$this->db->lastInsertId();
        }
        $details = ['name'=>$name,'active'=>$active];
        if (array_key_exists('branch_ids',$input)) {
            $branches=$this->ids($input['branch_ids']);
            $allowed=array_column($this->rows('SELECT BranchID FROM branch WHERE IsActive=1'),'BranchID');
            if (array_diff($branches,$allowed)) throw new DomainException('Choose active branches only.');
            $this->rows('DELETE FROM role_branch WHERE RoleID=?',[$id]);
            foreach ($branches as $branch) $this->rows('INSERT INTO role_branch(RoleID,BranchID) VALUES(?,?)',[$id,$branch]);
            $details['branch_ids']=$branches;
        }
        if (array_key_exists('permission_ids',$input)) {
            $ids = $this->ids($input['permission_ids']);
            $available = array_column(array_filter($this->permissions(),fn($p)=>!$p['reserved']),'id');
            if (array_diff($ids,$available)) throw new DomainException('Unknown permission.');
            $this->assertDelegable($ids);
            $this->rows('DELETE FROM role_permission WHERE RoleID=?',[$id]);
            foreach ($ids as $pid) {
                $this->rows('INSERT INTO role_permission(RoleID,PermissionID) VALUES (?,?)',[$id,$pid]);
            }
            $details['permission_ids'] = $ids;
        }
        $this->log($action,'Role',$id,$details);
        return ['status'=>'success','role_id'=>$id];
    }
}
