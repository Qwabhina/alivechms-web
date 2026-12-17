<?php
declare(strict_types=1);

namespace AliveChMS\Core\Financial;

use AliveChMS\Core\System\Database;
use PDO;

final class FinanceOptions
{
    public static function get(string $module): array
    {
        $db=Database::getInstance()->getConnection();
        $years=$db->query("SELECT f.*,BranchName FROM fiscal_year f JOIN branch USING(BranchID)
            WHERE Status IN ('Active','Closed') ORDER BY Status,StartDate DESC,FiscalYearID")->fetchAll(PDO::FETCH_ASSOC);
        $query=match ($module) {
            'budget'=>'SELECT SubcategoryID id, CONCAT(CategoryType," · ",SubcategoryName) label FROM budget_item_category WHERE IsActive=1',
            'pledge'=>'SELECT PledgeTypeID id,PledgeTypeName label FROM pledge_type WHERE IsActive=1',
            'expense'=>'SELECT ExpCategoryID id,CategoryName label FROM expense_category WHERE IsActive=1',
            default=>null
        };
        return ['years'=>$years,'categories'=>$query?$db->query($query.' ORDER BY label')->fetchAll(PDO::FETCH_ASSOC):[]];
    }

    public static function members(int $year,string $term): array
    {
        $stmt=Database::getInstance()->getConnection()->prepare("SELECT MbrID id, CONCAT_WS(' ',MbrFirstName,MbrFamilyName,MbrUniqueID) label
            FROM churchmember JOIN fiscal_year USING(BranchID) WHERE Deleted=0 AND FiscalYearID=? AND Status='Active'
            AND CONCAT_WS(' ',MbrFirstName,MbrFamilyName,MbrUniqueID) LIKE ? ORDER BY MbrFamilyName,MbrID LIMIT 50");
        $stmt->execute([$year,'%'.$term.'%']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
