<?php
declare(strict_types=1);

namespace AliveChMS\Core\Identity;

use DomainException;

final class UserAdministration extends Administration
{
    private const FIELDS = "m.MbrID,m.MbrUniqueID,m.MbrFirstName,m.MbrFamilyName,
        CONCAT_WS(' ',m.MbrFirstName,m.MbrFamilyName) FullName,m.MbrEmailAddress MbrEmail,
        m.MbrProfilePicture ProfilePhoto,u.UserID,u.Username,u.IsActive,u.LastLoginAt,u.CreatedAt";
    private const CURRENT = 'mr.IsActive=1 AND (mr.StartDate IS NULL OR mr.StartDate<=CURDATE())
        AND (mr.EndDate IS NULL OR mr.EndDate>=CURDATE())';

    public function roles(int $member): array
    {
        return $this->rows('SELECT r.RoleID,r.RoleName,r.RoleDescription Description,r.IsActive,mr.StartDate,mr.EndDate
            FROM member_role mr JOIN church_role r USING(RoleID) WHERE mr.MbrID=? AND r.IsActive=1 AND '.self::CURRENT,[$member]);
    }

    public function directory(array $filters, int $page, int $limit, bool $eligible=false): array
    {
        $from = ' FROM churchmember m LEFT JOIN user_authentication u USING(MbrID) WHERE m.Deleted=0';
        $from .= $eligible ? " AND u.UserID IS NULL AND m.MbrEmailAddress IS NOT NULL AND m.MbrEmailAddress<>''" : ' AND u.UserID IS NOT NULL';
        $params = [];
        $text = trim($filters['search'] ?? $filters['query'] ?? '');
        if ($text !== '') {
            $from .= " AND CONCAT_WS(' ',m.MbrFirstName,m.MbrFamilyName,m.MbrEmailAddress,m.MbrUniqueID,u.Username) LIKE ?";
            $params[] = "%$text%";
        }
        if (isset($filters['is_active'])) {
            $from .= ' AND u.IsActive=?';
            $params[] = (int)filter_var($filters['is_active'],FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($filters['role_id'])) {
            $from .= ' AND EXISTS (SELECT 1 FROM member_role mr WHERE mr.MbrID=m.MbrID AND mr.RoleID=? AND '.self::CURRENT.')';
            $params[] = (int)$filters['role_id'];
        }
        $sort = ['user'=>'m.MbrFirstName','username'=>'u.Username','last_login'=>'u.LastLoginAt',
            'MbrFirstName'=>'m.MbrFirstName','MbrFamilyName'=>'m.MbrFamilyName','LastLoginAt'=>'u.LastLoginAt'][$filters['sort_by'] ?? ''] ?? 'u.CreatedAt';
        $dir = strtoupper($filters['sort_dir'] ?? '') === 'ASC' ? 'ASC' : 'DESC';
        $offset = ($page-1)*$limit;
        $total = (int)$this->rows('SELECT COUNT(*) n'.$from,$params)[0]['n'];
        $users = $this->rows('SELECT '.self::FIELDS.$from." ORDER BY $sort $dir,m.MbrID LIMIT $limit OFFSET $offset",$params);
        foreach ($users as &$user) {
            $user['IsActive'] = (bool)$user['IsActive'];
            $user['HasLogin'] = !$eligible;
            $user['roles'] = $eligible ? [] : $this->roles((int)$user['MbrID']);
        }
        return ['data'=>$users,'meta'=>compact('total','page','limit')];
    }

    public function stats(): array
    {
        return $this->rows("SELECT COUNT(*) total_users,COUNT(IF(u.IsActive=1,1,NULL)) active_users,
            COUNT(IF(u.IsActive=0,1,NULL)) inactive_users,COUNT(IF(DATE(u.LastLoginAt)=CURDATE(),1,NULL)) logged_in_today,
            COUNT(IF(u.CreatedAt>=DATE_FORMAT(CURDATE(),'%Y-%m-01'),1,NULL)) new_this_month
            FROM user_authentication u JOIN churchmember m USING(MbrID) WHERE m.Deleted=0")[0];
    }

    public function activity(int $member, int $page, int $limit): array
    {
        $offset = ($page-1)*$limit;
        return $this->rows("SELECT a.id LogID,a.action ActivityType,CONCAT_WS(' #',a.entity_type,a.entity_id) Description,
            a.created_at CreatedAt FROM audit_log a JOIN user_authentication u ON a.user_id=u.UserID
            WHERE u.MbrID=? ORDER BY a.created_at DESC,a.id DESC LIMIT $limit OFFSET $offset",[$member]);
    }

    private function password(array $input): string
    {
        $password = $input['password'] ?? '';
        if (!is_string($password) || strlen($password)<8 || strlen($password)>72) {
            throw new DomainException('Password must contain 8 to 72 bytes.');
        }
        return password_hash($password,PASSWORD_DEFAULT);
    }

    private function assign(int $member, array $input): void
    {
        $ids = $this->ids($input['role_ids'] ?? null);
        $current = array_column($this->roles($member),'RoleID');
        if ($input['replace'] ?? false) {
            foreach (array_diff($current,$ids) as $id) {
                $this->rows('UPDATE member_role mr SET IsActive=0 WHERE MbrID=? AND RoleID=? AND '.self::CURRENT,[$member,$id]);
            }
        }
        foreach (array_diff($ids,$current) as $id) {
            if (!$this->rows('SELECT RoleID FROM church_role WHERE RoleID=? AND IsActive=1 AND IsSystemRole=0 FOR UPDATE',[$id])) {
                throw new DomainException('Choose active, non-system roles.');
            }
            $this->assertDelegable($this->roleGrants($id));
            $this->rows('INSERT INTO member_role(MbrID,RoleID,AssignedBy,StartDate) VALUES (?,?,?,CURDATE())',[$member,$id,$this->member]);
        }
    }

    public function change(string $action, array $members, array $input): array
    {
        $members = $this->ids($members);
        if (!$members || count($members)>100) throw new DomainException('Choose between 1 and 100 accounts.');
        sort($members);
        foreach ($members as $member) {
            if ($member === $this->member) throw new DomainException('You cannot change your own account here.');
            $row = $this->rows('SELECT m.MbrEmailAddress,u.UserID FROM churchmember m LEFT JOIN user_authentication u USING(MbrID)
                WHERE m.MbrID=? AND m.Deleted=0 FOR UPDATE',[$member])[0] ?? null;
            if (!$row || $this->rows('SELECT 1 FROM member_role JOIN church_role USING(RoleID)
                WHERE MbrID=? AND IsSystemRole=1 AND member_role.IsActive=1',[$member])) {
                throw new DomainException('Member missing or protected.');
            }
            if (BranchAccess::branch()!==null && $this->rows('SELECT 1 FROM member_role mr
                JOIN role_branch rb USING(RoleID) WHERE mr.MbrID=? AND mr.IsActive=1 AND rb.BranchID<>?',
                [$member,BranchAccess::branch()])) {
                throw new DomainException('Only a Super Admin can change a multi-branch account.');
            }
            $this->assertDelegable(array_column($this->rows('SELECT DISTINCT rp.PermissionID FROM member_role mr
                JOIN role_permission rp USING(RoleID) JOIN permission p USING(PermissionID)
                WHERE mr.MbrID=? AND mr.IsActive=1 AND p.IsActive=1',[$member]),'PermissionID'));
            $uid = (int)$row['UserID'];
            if (!$uid && $action !== 'grant-access') throw new DomainException('Account not found.');
            $details = ['member_id'=>$member];
            switch ($action) {
                case 'grant-access':
                    $name = trim($input['username'] ?? '');
                    if ($uid || !preg_match('/^[a-zA-Z0-9_.@-]{3,100}$/D',$name) || !filter_var($row['MbrEmailAddress'],FILTER_VALIDATE_EMAIL)) {
                        throw new DomainException('Check the username, member email and existing access.');
                    }
                    $this->rows('INSERT INTO user_authentication(MbrID,Username,Email,PasswordHash,IsActive) VALUES (?,?,?,?,?)',
                        [$member,$name,$row['MbrEmailAddress'],$this->password($input),(int)($input['is_active'] ?? true)]);
                    $uid = (int)$this->db->lastInsertId();
                    if (!empty($input['role_ids'])) $this->assign($member,$input);
                    break;
                case 'assign-roles':
                    $this->assign($member,$input);
                    break;
                case 'toggle-active':
                    if (!is_bool($input['is_active'] ?? null)) throw new DomainException('Choose an account status.');
                    $details['active'] = $input['is_active'];
                    $this->rows('UPDATE user_authentication SET IsActive=? WHERE UserID=?',[(int)$input['is_active'],$uid]);
                    break;
                case 'reset-password':
                    $this->rows('UPDATE user_authentication SET PasswordHash=?,PasswordChangedAt=NOW(),IsLocked=0,FailedLoginAttempts=0 WHERE UserID=?',
                        [$this->password($input),$uid]);
                    break;
                case 'revoke-access':
                    $this->rows('DELETE FROM user_authentication WHERE UserID=?',[$uid]);
                    break;
                default: throw new DomainException('Unknown account operation.');
            }
            if ($action === 'reset-password' || ($action === 'toggle-active' && !$input['is_active'])) {
                $this->rows('UPDATE user_sessions SET IsRevoked=1,RevokedAt=NOW() WHERE UserID=? AND IsRevoked=0',[$uid]);
            }
            if (in_array($action,['grant-access','assign-roles'],true)) $details['roles'] = array_column($this->roles($member),'RoleID');
            $this->log(strtoupper(str_replace('-','_',$action)),'User',$uid,$details);
        }
        return ['status'=>'success','affected'=>count($members)];
    }
}
