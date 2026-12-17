<?php
declare(strict_types=1);
namespace AliveChMS\Core\Identity;

use AliveChMS\Core\System\Database;
use PDO;
use DomainException;

/** Resolve grants per request from current assignments, never from the token's role names. */
final class BranchAccess
{
    private static ?array $current=null;

    public static function resolve(PDO $db,int $member,?int $requested=null): array
    {
        $query=$db->prepare("SELECT m.BranchID home,r.RoleID,r.IsSystemRole,p.PermissionName,
                b.BranchID,b.BranchName
            FROM churchmember m
            LEFT JOIN member_role mr ON m.MbrID=mr.MbrID AND mr.IsActive=1
                AND (mr.StartDate IS NULL OR mr.StartDate<=CURDATE())
                AND (mr.EndDate IS NULL OR mr.EndDate>=CURDATE())
            LEFT JOIN church_role r ON mr.RoleID=r.RoleID AND r.IsActive=1
            LEFT JOIN role_branch rb ON rb.RoleID=r.RoleID
            LEFT JOIN branch b ON (b.BranchID=m.BranchID OR b.BranchID=rb.BranchID) AND b.IsActive=1
            LEFT JOIN role_permission rp ON rp.RoleID=r.RoleID
            LEFT JOIN permission p ON p.PermissionID=rp.PermissionID AND p.IsActive=1
            WHERE m.MbrID=? AND m.Deleted=0");
        $query->execute([$member]);
        $rows=$query->fetchAll(PDO::FETCH_ASSOC);
        $home=(int)($rows[0]['home'] ?? 0);
        $super=false;
        $options=[];
        foreach ($rows as $row) {
            if ($row['IsSystemRole'] && $row['PermissionName']==='reports.dashboard') $super=true;
            if ($row['BranchID']) $options[(int)$row['BranchID']]=$row['BranchName'];
        }
        $branch=$super ? null : ($requested ?? $home);
        if (!$super && (!isset($options[$home]) || !isset($options[$branch])))
            throw new DomainException('Branch access denied.');
        $grants=[];
        foreach ($rows as $row) {
            $key=$row['PermissionName'];
            if (!$key || (!$super && (int)$row['BranchID']!==$branch)) continue;
            if (!$super && self::reserved($key)) continue;
            $grants[$key]=true;
        }
        return ['member'=>$member,'branch'=>$branch,'options'=>$super?[]:$options,'permissions'=>array_keys($grants)];
    }

    public static function reserved(string $key): bool
    {
        return in_array($key,['reports.dashboard','audit.view','branches.create','settings.edit'],true)
            || str_starts_with($key,'roles.')
            || (str_starts_with($key,'reference_data.') && $key!=='reference_data.view');
    }

    public static function session(int $member,bool $login=false): array
    {
        $requested=$login ? null : self::requestedBranch();
        $db=Database::getInstance()->getConnection();
        try {
            $scope=self::resolve($db,$member,$requested);
        } catch (DomainException $e) {
            if ($requested===null) throw $e;
            // Refresh after revocation returns to the home branch.
            $scope=self::resolve($db,$member);
        }
        return ['permissions'=>$scope['permissions'],'active_branch'=>$scope['branch'],'branch_options'=>$scope['options']];
    }

    public static function requestedBranch(): ?int
    {
        $header=$_SERVER['HTTP_X_BRANCH_ID'] ?? null;
        if ($header===null) return null;

        $branch=filter_var($header,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($branch===false) throw new DomainException('Invalid branch header.');
        return $branch;
    }

    public static function activate(PDO $db,int $member,?int $requested): void
    {
        if (self::$current!==null) {
            if (self::$current['member']!==$member) throw new DomainException('Account mismatch');
            return;
        }
        $scope=self::resolve($db,$member,$requested);
        if ($scope['branch']!==null) {
            foreach (['branch','branch_id','BranchID'] as $key) {
                if (isset($_GET[$key]) && $_GET[$key]!=='' &&
                    filter_var($_GET[$key],FILTER_VALIDATE_INT)!==$scope['branch'])
                    throw new DomainException('Branch access denied.');
            }
        }
        if ($scope['branch']!==null) {
            $base=$db->query('SELECT DATABASE()')->fetchColumn();
            if (!preg_match('/^[A-Za-z0-9_]{1,54}$/D',$base)) throw new DomainException('Invalid schema');
            $db->exec('SET @onechurch_branch='.(int)$scope['branch']);
            $db->exec("USE `{$base}_branch`");
        }
        self::$current=$scope;
    }

    public static function branch(): ?int { return self::$current['branch'] ?? null; }

    public static function permissions(int $member): array
    {
        if (self::$current!==null)
            return self::$current['member']===$member ? self::$current['permissions'] : [];
        return self::resolve(Database::getInstance()->getConnection(),$member)['permissions'];
    }
}
