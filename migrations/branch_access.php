<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require_once $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
$db=AliveChMS\Core\System\Database::getInstance()->getConnection();
$base=$db->query('SELECT DATABASE()')->fetchColumn();
if (!preg_match('/^[A-Za-z0-9_]{1,54}$/D',$base)) throw new RuntimeException('Unsupported database name');
$scope=$base.'_branch';
require __DIR__.'/operational_storage.php';
$db->exec("CREATE TABLE IF NOT EXISTS role_branch (
    RoleID INT NOT NULL, BranchID INT NOT NULL, PRIMARY KEY(RoleID,BranchID),
    FOREIGN KEY(RoleID) REFERENCES church_role(RoleID) ON DELETE CASCADE,
    FOREIGN KEY(BranchID) REFERENCES branch(BranchID) ON DELETE CASCADE
) ENGINE=InnoDB");
foreach (['communication','communication_template','sermon'] as $table) {
    $db->exec("ALTER TABLE $table ADD COLUMN IF NOT EXISTS OwnerBranchID INT NULL");
}

// One view schema for all branches. The session variable belongs to a nonpersistent PDO connection.
// No copies of church data. WITH CHECK OPTION protects inserts and updates as well as reads.
$db->exec("CREATE DATABASE IF NOT EXISTS `$scope` CHARACTER SET utf8mb4");
if ($db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$scope' AND table_type='BASE TABLE'")->fetchColumn())
    throw new RuntimeException('Branch schema name already in use');
$db->exec("CREATE OR REPLACE FUNCTION `$scope`.active_branch() RETURNS INT NO SQL SQL SECURITY INVOKER RETURN @onechurch_branch");
$b="`$scope`.active_branch()";
$filters=[];
foreach (explode(' ','branch churchmember church_budget church_event church_group contribution document expense family fiscal_year pledge_campaign visitor asset') as $table)
    $filters[$table]="BranchID=$b";
foreach (['communication','communication_template','sermon'] as $table)
    $filters[$table]="OwnerBranchID=$b";

$relations=[
    'churchmember MbrID'=>'member_role member_membership_type member_milestone member_phone member_volunteer_role event_attendance event_volunteer family_member group_member pledge communication_delivery user_authentication contribution:MbrID? church_group:GroupLeaderID? family:HeadOfHouseholdID? visitor:ConvertedToMemberID? visitor:AssignedFollowUpPerson? asset:AssignedTo? asset:DonorID? communication:TargetMemberID?',
    'family FamilyID'=>'family_member churchmember:FamilyID?',
    'church_group GroupID'=>'group_member communication:TargetGroupID?',
    'church_event EventID'=>'event_attendance event_volunteer visitor_visit:EventID? sermon:EventID?',
    'visitor VisitorID'=>'visitor_followup visitor_visit',
    'asset AssetID'=>'asset_maintenance',
    'expense ExpID'=>'expense_audit expense_approval',
    'church_budget BudgetID'=>'budget_item budget_approval',
    'contribution ContributionID'=>'contribution_audit pledge_payment:ContributionID?',
    'pledge_campaign CampaignID'=>'pledge:CampaignID?',
    'fiscal_year FiscalYearID'=>'pledge church_budget expense contribution',
    'document DocumentID'=>'document_content',
    'communication CommID'=>'communication_delivery',
];
foreach ($relations as $parent=>$children) {
    [$table,$pk]=explode(' ',$parent);
    $owner=$table==='communication'?'OwnerBranchID':'BranchID';
    foreach (explode(' ',$children) as $spec) {
        [$child,$column]=explode(':',$spec.':');
        $column=$column ?: $pk;
        $nullable=str_ends_with($column,'?');
        $column=rtrim($column,'?');
        $test="$column IN (SELECT $pk FROM `$base`.$table WHERE $owner=$b)";
        if ($nullable) $test="($column IS NULL OR $test)";
        $filters[$child]=($filters[$child] ?? '1').' AND '.$test;
    }
}
$filters['pledge_payment']="PledgeID IN (SELECT PledgeID FROM `$base`.pledge WHERE MbrID IN
    (SELECT MbrID FROM `$base`.churchmember WHERE BranchID=$b)) AND ".$filters['pledge_payment'];
$filters['communication'].=" AND (TargetBranchID IS NULL OR TargetBranchID=$b)";
$filters['user_sessions']="UserID IN (SELECT u.UserID FROM `$base`.user_authentication u
    JOIN `$base`.churchmember m USING (MbrID) WHERE m.BranchID=$b)";
$db->exec('ALTER TABLE audit_log ADD COLUMN IF NOT EXISTS BranchID INT NULL');
$filters['audit_log']="BranchID=$b";

// Explicitly shared reference data. New tables are inaccessible until classified.
$shared='asset_condition asset_status budget_item_category communication_channel communication_status contribution_type document_category education_level expense_category family_relationship group_type marital_status membership_status membership_type milestone_type payment_method phone_type pledge_type volunteer_role system_setting church_role permission permission_category role_permission role_branch operational_archive';
foreach (explode(' ',$shared) as $table) $filters[$table]='1';
foreach ($filters as $table=>$where) {
    $db->exec("CREATE OR REPLACE ALGORITHM=MERGE SQL SECURITY INVOKER VIEW `$scope`.$table AS
        SELECT * FROM `$base`.$table WHERE $where WITH CASCADED CHECK OPTION");
}

$db->beginTransaction();
try {
    $addGroup=$db->prepare('INSERT INTO permission_category(CategoryName) SELECT ? WHERE NOT EXISTS
        (SELECT 1 FROM permission_category WHERE CategoryName=?)');
    $categories=array_unique(array_map(PermissionCatalog::group(...),PermissionCatalog::actions()));
    foreach ($categories as $category) $addGroup->execute([$category,$category]);
    $groups=$db->query('SELECT CategoryName,CategoryID FROM permission_category')->fetchAll(PDO::FETCH_KEY_PAIR);
    $find=$db->prepare('SELECT PermissionID FROM permission WHERE PermissionName=?');
    $insert=$db->prepare('INSERT INTO permission(PermissionName,CategoryID,PermissionDescription) VALUES(?,?,?)');
    $copy=$db->prepare('INSERT INTO role_permission(RoleID,PermissionID)
        SELECT rp.RoleID,? FROM role_permission rp JOIN permission p USING(PermissionID)
        WHERE rp.PermissionID=? AND p.IsActive=1 AND NOT EXISTS
        (SELECT 1 FROM role_permission other WHERE other.RoleID=rp.RoleID AND other.PermissionID=?)');
    foreach (PermissionCatalog::REPLACEMENTS as $old=>$keys) {
        $find->execute([$old]);
        $prior=$find->fetchColumn();
        foreach ($keys as $key) {
            $find->execute([$key]);
            $existing=$id=$find->fetchColumn();
            $description=PermissionCatalog::description($key);
            if (!$id) {
                $insert->execute([$key,$groups[PermissionCatalog::group($key)],$description]);
                $id=$db->lastInsertId();
            }
            $db->prepare('UPDATE permission SET PermissionDescription=? WHERE PermissionID=?')->execute([$description,$id]);
            if ($prior && $id!=$prior && (!in_array($old,$keys,true) || !$existing)) $copy->execute([$id,$prior,$id]);
        }
        if ($prior && !in_array($old,$keys,true)) {
            $db->prepare('DELETE FROM role_permission WHERE PermissionID=?')->execute([$prior]);
            $db->prepare('UPDATE permission SET IsActive=0 WHERE PermissionID=?')->execute([$prior]);
        }
    }
    $db->commit();
    echo "Branch scope and permissions synchronized.\n";
} catch(Throwable $e) {
    $db->rollBack();
    throw $e;
}
