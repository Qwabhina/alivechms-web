<?php
declare(strict_types=1);

use AliveChMS\Core\Financial\FinanceWorkflow;
use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV']!=='development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) throw new RuntimeException('Local only');
$db=AliveChMS\Core\System\Database::getInstance()->getConnection();
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required');
function verifyFinance(bool $value,string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function rejectFinance(callable $operation,string $label): void {
    try { $operation(); } catch (DomainException) { verifyFinance(true,$label); return; }
    throw new RuntimeException($label);
}
use AliveChMS\Core\Financial\Expense;
use AliveChMS\Core\Financial\Budget;
use AliveChMS\Core\Financial\Pledge;
use AliveChMS\Core\Financial\Finance;

$w=new FinanceWorkflow($db,1,1);
$year=$db->query('SELECT StartDate FROM fiscal_year WHERE FiscalYearID=1')->fetchColumn();
$counts=fn()=>array_map(fn($table)=>$db->query("SELECT COUNT(*) FROM $table")->fetchColumn(),
    ['expense','expense_approval','pledge','pledge_payment','church_budget','budget_item','budget_approval','audit_log']);
$before=$counts();
$db->beginTransaction();
try {
    $grants=$db->query('SELECT PermissionName FROM permission JOIN permission_category USING(CategoryID) WHERE CategoryName="Finance" AND IsActive=1')->fetchAll(PDO::FETCH_COLUMN);
    verifyFinance(!array_diff(array_keys(PermissionCatalog::FINANCE),$grants),'Finance grants');
    $current=getenv('CHECK_CURRENT_EXPENSES')==='1';
    $baseline=$db->query("SELECT COUNT(*) n,SUM(IF(ApprovalStatus='Approved',ExpAmount,0)) approved FROM expense WHERE FiscalYearID=1 AND Deleted=0")->fetch();
    $initial=$current?(int)$baseline['n']:16;
    $approved=$current?(float)$baseline['approved']:3210;
    $e=Expense::get(2);
    verifyFinance($e['ExpenseStatus']===($current?$db->query('SELECT ApprovalStatus FROM expense WHERE ExpID=2')->fetchColumn():'Pending') && (float)$e['ExpenseAmount']===140.0,'seed expense detail');
    $base=['fiscal_year_id'=>1,'amount'=>'1.23','title'=>'Test','category_id'=>1,'expense_date'=>$year];
    rejectFinance(fn()=>$w->expense('create',0,$base+['branch_id'=>2]),'branch mismatch');
    rejectFinance(fn()=>$w->expense('create',0,['fiscal_year_id'=>3]+$base),'closed fiscal year');
    rejectFinance(fn()=>$w->expense('create',0,['expense_date'=>'2024-01-01']+$base),'outside fiscal year');
    foreach (['approve','reject','cancel','delete'] as $action) {
        $id=$w->expense('create',0,$base)['expense_id'];
        verifyFinance(Expense::get($id)['ExpenseStatus']==='Pending','pending detail');
        $w->expense('update',$id,['amount'=>'9.56']);
        verifyFinance((float)Expense::get($id)['ExpenseAmount']===9.56,'expense edit');
        if (in_array($action,['approve','reject'])) {
            $w->expense('review',$id,['action'=>$action,'remarks'=>'Test']);
            $row=Expense::get($id);
            verifyFinance($row['ExpenseStatus']===($action==='approve'?'Approved':'Rejected') && $row['ApprovalRemarks']==='Test',$action);
        } else $w->expense($action,$id,[]);
        rejectFinance(fn()=>$w->expense('review',$id,['action'=>'approve']),'immutable '.$action);
    }
    verifyFinance(Expense::getStats(1)['total_count']===$initial+3,'exclude deleted');
    verifyFinance(round(Finance::getIncomeStatement(1)['totals']['net'],2)===round(8295-$approved-9.56,2),'approved spending only');
    verifyFinance((float)Budget::get(1)['TotalAmount']===24000.0,'seeded budget');
    $line=['category'=>'Lights','subcategory_id'=>1,'amount'=>'3.01'];
    foreach (['approve','reject'] as $action) {
        $id=$w->budget('create',0,$base+['items'=>[$line]])['budget_id'];
        $w->budget('update',$id,['title'=>'Updated']);
        $item=Budget::get($id)['items'][0]['ItemID'];
        $w->budget('add',$id,$line);
        $w->budget('edit',$id,['amount'=>'2.99']+$line,(int)$item);
        verifyFinance((float)Budget::get($id)['TotalAmount']===6.0,'line totals');
        rejectFinance(fn()=>$w->budget('delete',$id,[],(int)Budget::get(1)['items'][0]['ItemID']),'line ownership');
        $w->budget('delete',$id,[],(int)$item);
        verifyFinance((float)Budget::get($id)['TotalAmount']===3.01,'line removal');
        $w->budget('submit',$id);
        rejectFinance(fn()=>$w->budget('add',$id,$line),'freeze submitted');
        $w->budget('review',$id,['action'=>$action,'remarks'=>'Checked']);
        verifyFinance(Budget::get($id)['history'][0]['ApprovalComments']==='Checked','budget '.$action);
        rejectFinance(fn()=>$w->budget('review',$id,['action'=>'approve']),'single review');
    }
    verifyFinance(round(Finance::getBudgetVsActual(1)['totals']['budget'],2)===24003.01,'approved budget only');
    $p=$base+['member_id'=>1,'pledge_type_id'=>1,'pledge_date'=>$year];
    rejectFinance(fn()=>$w->pledge(0,['member_id'=>48]+$p),'wrong member branch');
    $id=$w->pledge(0,$p)['pledge_id'];
    $w->pledge($id,['amount'=>'1.01']);
    $payment=['payment_date'=>$year,'amount'=>'0.99'];
    $w->payment($id,$payment);
    verifyFinance(round(Pledge::get($id)['balance'],2)===0.02,'partial payment');
    rejectFinance(fn()=>$w->pledge($id,['amount'=>'0.98']),'reduce below paid');
    rejectFinance(fn()=>$w->payment($id,$payment),'overpayment');
    rejectFinance(fn()=>$w->payment($id,['amount'=>'0.001']+$payment),'fractional cent');
    $w->payment($id,['amount'=>'0.02']+$payment);
    $row=Pledge::get($id);
    verifyFinance($row['Status']==='Fulfilled' && count($row['payments'])===2 && $row['balance']==0,'payment history and fulfillment');
    rejectFinance(fn()=>$w->payment($id,$payment),'fulfilled lock');
    verifyFinance(Finance::getIncomeStatement(1)['totals']['income']==8295,'no double-counting payments');
    verifyFinance($counts()[7]>$before[7],'audit entries');
} finally {
    $db->rollBack();
}
verifyFinance($counts()===$before,'rollback');
