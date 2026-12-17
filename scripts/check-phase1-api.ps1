#requires -Version 7.0
param([switch]$TestTemporaryRole, [switch]$TestTemporarySettings)
# Run from a private terminal. Only the local demo host is used.
$ProgressPreference = 'SilentlyContinue'
$ErrorActionPreference = 'Stop'
$base = 'http://www.onechurch.com/'
$addresses = [Net.Dns]::GetHostAddresses('www.onechurch.com')
if (!$addresses -or ($addresses | Where-Object { -not [Net.IPAddress]::IsLoopback($_) })) {
    throw 'OneChurch must resolve only to loopback.'
}
$opts = @{ NoProxy=$true; MaximumRedirection=0; TimeoutSec=15 }
$baseline=@{records=16;pending=3;detail='Pending';approved=3210}
if ($env:CHECK_CURRENT_EXPENSES -eq '1') {
    $baseline = (& C:/xampp/php/php.exe "$PSScriptRoot/expense-baseline.php") | ConvertFrom-Json
    if ($LASTEXITCODE -or !$baseline.records) { throw 'Expense baseline unavailable' }
}
$net=8295-[decimal]$baseline.approved
$password = Read-Host 'Local demo admin password' -MaskInput
$body = @{userid='admin';passkey=$password} | ConvertTo-Json -Compress
try {
    $login = Invoke-RestMethod @opts ($base+'auth/login') -Method Post -ContentType application/json -Body $body -SessionVariable web
} finally {
    Remove-Variable password,body
}
if (!$login.data.access_token) { throw 'Login failed' }
$headers = @{Authorization="Bearer $($login.data.access_token)"}
$failed = 0
try {
    $required = 'reports.membership','reports.attendance','reports.dashboard','users.view','users.create','users.activate','users.deactivate','users.reset','users.revoke','audit.view','members.view','members.edit','members.create','groups.view','groups.create','groups.edit','groups.delete','groups.add','groups.remove','events.view','finances.view','expenses.view','expenses.edit','expenses.approve','budgets.create','budgets.edit','budgets.view','budgets.submit','budgets.approve','pledges.view','pledges.pay','reports.income','reports.variance','reports.spending','reports.giving','reports.balance','roles.view','roles.create','roles.edit','roles.delete','roles.grant','roles.assign','settings.view','branches.view','fiscal_years.view','reference_data.view'
    $required += 'visitors.follow','visitors.visit','visitors.convert','attendance.view','attendance.record','volunteers.create','volunteers.end','volunteers.edit','milestones.create','milestones.edit','milestones.archive','communications.view','communications.create','communications.edit','communications.send','communications.simulate','communications.history','templates.create','templates.edit','templates.archive','assets.create','assets.edit','assets.retire','maintenance.create','maintenance.edit','documents.override','sermons.create','sermons.edit','sermons.archive'
    foreach ($grant in $required) {
        if ($grant -notin $login.data.user.permissions) { throw "Seeded sidebar missing $grant" }
    }
    'PASS seeded menu permissions'
    $cases = [ordered]@{
     'operations/visitors' = { $j.data.rows.Count -eq 12 -and 'follow' -in $j.data.actions }
     'operations/visitors/timeline/1' = { $j.data.Count -eq 2 }
     'operations/milestones' = { $j.data.rows.Count -eq 24 }
     'operations/volunteers' = {
       $ushers = @($j.data.rows | Where-Object VolunteerRoleID -eq 1 | ForEach-Object { [int]$_.MbrID })
       @((1,2,3,4,33,34,35,36) | Where-Object { $_ -notin $ushers }).Count -eq 0 -and 'end' -in $j.data.actions
     }
     'operations/assignments?event=1' = { $j.data.rows.Count -eq 1 }
     'operations/attendance?event=1' = { $j.data.rows.Count -eq 48 -and @($j.data.rows | Where-Object Status -eq 'Present').Count -eq 10 }
     'operations/assets' = { $j.data.rows.Count -ge 2 }
     'operations/maintenance' = { $j.data.options.assets.Count -ge 2 }
     'operations/documents' = { $j.data.options.categories.Count -ge 3 -and 'download' -in $j.data.actions }
     'operations/sermons' = { $j.data.options.events.Count -eq 8 }
     'operations/messages' = { $j.data.options.channels.Count -ge 3 -and 'simulate' -in $j.data.actions -and 'send' -notin $j.data.actions }
     'operations/templates' = { 'create' -in $j.data.actions }
     'operations/history' = { $j.data.actions.Count -eq 0 }
     'reports/membership' = { $j.data.metrics.'Registered by end' -eq 48 -and $j.data.metrics.'Active now' -eq 45 }
     'reports/membership?branch=2&gender=Female' = { $j.data.metrics.'Registered by end' -eq 8 }
     'reports/membership?from=2024-01-01' = { $j.data.metrics.'New registrations' -eq 48 }
     'reports/attendance' = { $j.data.metrics.Visits -eq 40 -and $j.data.metrics.'Repeat attendees' -eq 20 }
     'reports/attendance?branch=1' = { $j.data.metrics.Visits -eq 20 -and $j.data.tables.'Event breakdown'.Count -eq 2 }
     'reports/attendance?age=Under%2018' = { $j.data.metrics.Visits -eq 0 }
     'reports/attendance?from=2024-01-01&to=2024-12-31' = { $j.data.metrics.Visits -eq 0 }

     'configuration/branches' = { $j.data.rows.Count -ge 2 -and 'Africa/Accra' -in $j.data.zones }
     'configuration/fiscal_years' = { $j.data.rows.Count -ge 4 -and $j.data.branches.Count -ge 2 }
     'configuration/reference_data/membership_status' = { $j.data.catalog.Count -eq 19 -and 'Active' -in $j.data.rows.name }
     'configuration/reference_data/payment_method' = { 'Cash' -in $j.data.rows.name }
     'fiscalyear/all?branch_id=1&status=Active' = { $j.pagination.total -eq 1 -and $j.data[0].BranchID -eq 1 }
     'branch/all' = { $j.pagination.total -ge 2 }
     'user/all?search=admin' = { $j.data.data[0].Username -eq 'admin' -and $j.data.data[0].roles[0].RoleName -eq 'Administrator' }
     'user/stats' = { $j.data.active_users -ge 1 }
     'user/eligible-members?query=Lamptey' = { $j.data.Count -gt 0 }
     'user/roles/1' = { $j.data.roles[0].RoleName -eq 'Administrator' }
     'user/activity-log/1' = { $j.data.data.Count -ge 1 }
     'role/branches' = { $j.data.Count -ge 2 -and 2 -in $j.data.id }
     'role/catalog' = { $j.data.Count -ge 4 }
     'permission/all' = { 'audit.view' -in $j.data.name -and @($j.data | Where-Object category -eq 'Settings').Count -eq 16 -and @($j.data | Where-Object category -eq 'Finance').Count -ge 19 }
     'permission/matrix' = { ($j.data | Where-Object { $_.role.name -eq 'Administrator' }).permissions.'reports.dashboard' }
     'audit/search?entity_type=Authentication&entity_id=1&limit=1' = { $j.pagination.total -ge 1 -and $j.data[0].action -eq 'LOGIN_SUCCESS' }
     'audit/user/1' = { $j.data.data.Count -gt 0 }
     'audit/entity/Authentication/1' = { $j.data.data.Count -gt 0 }
     'settings/all' = { $j.data.Count -gt 0 }
     'role/all' = { $j.data.Count -gt 0 }
     'event/all' = { $j.pagination.total -eq 8 }
     'event/view/1' = { $j.data.EventDate -and $j.data.StartTime -eq '09:00:00' }
     'event/all?branch_id=2&limit=2&page=2' = { $j.pagination.total -eq 4 -and $j.data.Count -eq 2 }
     'event/all?search=Workshop' = { $j.pagination.total -eq 2 }
     'group/all?name=Choir' = { $j.pagination.total -eq 2 -and $j.data[0].TotalMembers -eq 8 }
     'group/all?type_id=999' = { $j.pagination.total -eq 0 }
     'expense/options' = { $j.data.categories.Count -ge 4 }
     'expense/view/2' = { $j.data.ExpenseStatus -eq $baseline.detail -and [decimal]$j.data.ExpenseAmount -eq 140 }
     'expense/all?fiscal_year_id=1&status=Pending' = { $j.pagination.total -eq [int]$baseline.pending }
     'expense/all?fiscal_year_id=2&search=Electricity' = { $j.pagination.total -eq 4 }
     'expense/all?fiscal_year_id=3' = { $j.pagination.total -eq 0 }
     'budget/options' = { $j.data.categories.Count -ge 4 }
     'budget/all?fiscal_year_id=2' = { $j.pagination.total -eq 1 -and $j.data[0].BudgetID -eq 2 }
     'budget/view/1' = { $j.data.items.Count -eq 4 -and [decimal]$j.data.TotalAmount -eq 24000 }
     'pledge/options' = { $j.data.categories.Count -gt 0 }
     'pledge/members?year=2' = { $j.data.Count -eq 16 }
     'pledge/all?fiscal_year_id=1' = { $j.pagination.total -eq 4 }
     'pledge/stats?fiscal_year_id=1' = { $j.data.outstanding_amount -eq 1545 }
     'pledge/view/1' = { $j.data.payments.Count -eq 1 -and $j.data.balance -eq 450 }
     'finance/options' = { $j.data.years.Count -ge 4 }
     'finance/income-statement/1' = { $j.data.totals.net -eq $net }
     'finance/balance-sheet/1' = { $j.data.totals.equity -eq $net }
     'finance/contribution-summary/1' = { $j.data.totals.contributions -eq 8295 -and $j.data.totals.pledges -eq 2000 }
     'finance/income-statement/3' = { $j.data.totals.net -eq 0 }
     'expense/all?fiscal_year_id=1' = { $j.pagination.total -eq [int]$baseline.records }
     'expense/stats?fiscal_year_id=1' = { $j.data.approved_total -eq [decimal]$baseline.approved }
     'finance/budget-vs-actual/1' = { $j.data.totals.budget -eq 24000 -and $j.data.totals.actual -eq [decimal]$baseline.approved }
     'finance/expense-summary/1' = { $j.data.totals.expenses -eq [decimal]$baseline.approved }
     'membershiptype/all' = { $j.data.Count -eq 3 }
     'membershiptype/all?name=Full' = { $j.pagination.total -eq 1 }
     'membershiptype/view/2' = { $j.data.MshipTypeName -eq 'Associate' }
     'member/all?search=Mensah' = { $j.pagination.total -eq 2 }
     'dashboard/overview' = { $j.data.finance.net_balance -eq $net -and $j.data.members.total -eq 32 }
     'contribution/all?fiscal_year_id=1' = { $j.pagination.total -eq 60 }
     'family/all' = { $j.pagination.total -eq 24 }
    }
    foreach($path in $cases.Keys){
      $j=Invoke-RestMethod -SkipHttpErrorCheck @opts ($base+$path) -Headers $headers -WebSession $web -StatusCodeVariable code
      if($code -eq 200 -and $j -isnot [string] -and (& $cases[$path])){"PASS $path"}else{"FAIL $path $code $($j.message)"; $failed++}
    }
    foreach ($invalid in 'reports/membership?from=invalid','reports/attendance?branch=invalid') {
        $response=Invoke-WebRequest @opts ($base+$invalid) -Headers $headers -WebSession $web -SkipHttpErrorCheck
        if ($response.StatusCode -ne 422) { throw "Expected 422 for $invalid" }
        "PASS $invalid"
    }
    foreach ($test in @(
        @('Post','operations/attendance/record/1',@{marks=@()}),
        @('Post','operations/visitors/create',@{}),
        @('Post','operations/maintenance/create',@{}),
        @('Post','operations/messages/simulate/2147483647',@{}),
        @('Post','expense/review/2147483647',@{action='approve';remarks='Missing record'}),
        @('Post','budget/review/2147483647',@{action='reject';remarks='Missing record'}),
        @('Put','budget/submit/2147483647',@{}),
        @('Post','pledge/payment/2147483647',@{amount='1.00';payment_date='2026-01-01'}),
        @('Post','expense/create',@{amount='0';title='Invalid amount';fiscal_year_id=1;category_id=1;expense_date='2026-01-01'}),
        @('Post','budget/create',@{items=@();fiscal_year_id=1}),
        @('Post','pledge/create',@{amount='-1';fiscal_year_id=1})
    )) {
        $result=Invoke-WebRequest @opts ($base+$test[1]) -Headers $headers -WebSession $web -Method $test[0] -ContentType application/json -Body ($test[2] | ConvertTo-Json -Compress) -SkipHttpErrorCheck
        if ($result.StatusCode -ne 422) { throw "Unexpected validation response for $($test[1]) $($result.StatusCode)" }
        "PASS validation $($test[1])"
    }
    if ($TestTemporarySettings) {
        function Invoke-SettingsTestRequest($path, $method='Get', $payload=$null) {
            $argsForRequest=@{Headers=$headers; WebSession=$web; Method=$method}
            if ($null -ne $payload) {
                $argsForRequest.ContentType='application/json'
                $argsForRequest.Body=ConvertTo-Json -InputObject $payload -Compress
            }
            (Invoke-RestMethod @opts @argsForRequest ($base+'configuration/'+$path)).data
        }
        $tag='Check '+[guid]::NewGuid().ToString('N')
        $fy=Invoke-SettingsTestRequest 'fiscal_years'
        $year=1+[int](($fy.rows | Where-Object BranchID -eq 1 | Sort-Object EndDate -Descending | Select-Object -First 1).EndDate.Substring(0,4))
        foreach ($target in 'fiscal_years','reference_data/document_category') {
            $data=@{name=$tag}
            if ($target -eq 'fiscal_years') {
                $data.branch_id=1
                $data.start_date="$year-01-01"
                $data.end_date="$year-12-31"
            }
            $id=(Invoke-SettingsTestRequest "$target/create" 'Post' $data).id
            if (!$id) { throw "Missing $target ID" }
            try {
                $data.name=$tag+' edited'
                $null=Invoke-SettingsTestRequest "$target/update/$id" 'Put' $data
                $rows=(Invoke-SettingsTestRequest $target).rows
                $match=$rows | Where-Object { ($_.id -eq $id -and $_.name -eq $data.name) -or ($_.FiscalYearID -eq $id -and $_.FiscalYearName -eq $data.name -and $_.Status -eq 'Draft') }
                if (!$match) { throw "Failed to verify $target" }
                "PASS $target create and edit"
            } finally {
                $rows=(Invoke-SettingsTestRequest $target).rows
                $names=@($tag,($tag+' edited'))
                $owned=$rows | Where-Object { ($_.id -eq $id -and $_.name -in $names) -or ($_.FiscalYearID -eq $id -and $_.FiscalYearName -in $names -and $_.Status -eq 'Draft') }
                if (!$owned) { throw "Cannot confirm $target fixture ownership" }
                $null=Invoke-SettingsTestRequest "$target/delete/$id" 'Delete'
            }
            $rows=(Invoke-SettingsTestRequest $target).rows
            if ($rows | Where-Object { $_.id -eq $id -or $_.FiscalYearID -eq $id }) { throw "Cleanup failed for $target" }
            "PASS $target cleanup"
        }
    }
    if ($TestTemporaryRole) {
        $name = 'Sidebar check ' + [guid]::NewGuid().ToString('N')
        $catalog = Invoke-RestMethod @opts ($base+'permission/all') -Headers $headers -WebSession $web
        $permission = $catalog.data | Where-Object { $_.name -eq 'members.view' }
        if (!$permission.id) { throw 'Missing member grant' }
        $inputBody = @{name=$name;branch_ids=@(2);permission_ids=@($permission.id)} | ConvertTo-Json -Compress
        $created = Invoke-RestMethod @opts ($base+'role/create') -Headers $headers -WebSession $web -Method Post -ContentType application/json -Body $inputBody
        $id = [int]$created.data.role_id
        if ($id -le 0) { throw 'Temporary role creation failed' }
        try {
            $matrix = Invoke-RestMethod @opts ($base+'permission/matrix') -Headers $headers -WebSession $web
            $row = $matrix.data | Where-Object { $_.role.id -eq $id -and $_.role.name -eq $name }
            if (2 -notin $row.role.branch_ids) { throw 'Missing extra branch' }
            'PASS role branch assignment'
            if (!$row.permissions.'members.view') { throw 'Temporary grant missing' }
            'PASS new role and matrix'
            $edit = @{expected_permission_ids=@($permission.id);branch_ids=@();permission_ids=@()} | ConvertTo-Json -Compress
            $null = Invoke-RestMethod @opts ($base+"role/update/$id") -Headers $headers -WebSession $web -Method Put -ContentType application/json -Body $edit
            $matrix = Invoke-RestMethod @opts ($base+'permission/matrix') -Headers $headers -WebSession $web
            $row = $matrix.data | Where-Object { $_.role.id -eq $id }
            if ($row.role.branch_ids.Count -ne 0) { throw 'Branch removal failed' }
            'PASS role branch removal'
            if (!$row -or $row.permissions.'members.view') { throw 'Permission removal failed' }
            'PASS edit and read back permissions'
        } finally {
            $roles = Invoke-RestMethod @opts ($base+'role/catalog') -Headers $headers -WebSession $web
            if (!($roles.data | Where-Object { $_.id -eq $id -and $_.name -eq $name -and !$_.is_system })) {
                throw 'Temporary role identity mismatch. Cleanup skipped.'
            }
            $null = Invoke-RestMethod @opts ($base+"role/delete/$id") -Headers $headers -WebSession $web -Method Delete
        }
        $today = Get-Date -Format yyyy-MM-dd
        $history = Invoke-RestMethod @opts ($base+"audit/search?entity_type=Role&entity_id=$id&start_date=$today&end_date=$today&limit=1&page=2") -Headers $headers -WebSession $web
        if ($history.pagination.total -ne 3 -or $history.data[0].action -ne 'ROLE_UPDATED') { throw 'Audit history mismatch' }
        'PASS temporary role cleanup and paginated audit history'
    }
    $refresh = Invoke-RestMethod @opts ($base+'auth/refresh') -WebSession $web -Method Post -ContentType application/json -Body '{}'
    if (!$refresh.data.access_token -or 'reports.dashboard' -notin $refresh.data.user.permissions) {
        throw 'Dashboard permission missing on refresh'
    }
    $headers.Authorization = "Bearer $($refresh.data.access_token)"
    'PASS refreshed dashboard access'
} finally {
    $logout = Invoke-RestMethod @opts ($base+'auth/logout') -Headers $headers -WebSession $web -Method Post -ContentType application/json -Body '{}'
    if ($logout.status -ne 'success') { throw 'Logout failed' }
    'PASS logout'
}
if ($failed) { throw "$failed API checks failed" }
