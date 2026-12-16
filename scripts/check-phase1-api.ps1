#requires -Version 7.0
# Run from a private terminal. Only the local demo host is used.
$ErrorActionPreference = 'Stop'
$base = 'http://www.onechurch.com/'
$addresses = [Net.Dns]::GetHostAddresses('www.onechurch.com')
if (!$addresses -or ($addresses | Where-Object { -not [Net.IPAddress]::IsLoopback($_) })) {
    throw 'OneChurch must resolve only to loopback.'
}
$opts = @{ NoProxy=$true; MaximumRedirection=0; TimeoutSec=15 }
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
    $required = 'reports.super_admin','members.view','members.edit','members.create','groups.view','groups.manage','events.view','finances.view','expenses.view','roles.manage','settings.view'
    foreach ($grant in $required) {
        if ($grant -notin $login.data.user.permissions) { throw "Seeded sidebar missing $grant" }
    }
    'PASS seeded menu permissions'
    $cases = [ordered]@{
     'settings/all' = { $j.data.Count -gt 0 }
     'role/all' = { $j.data.Count -gt 0 }
     'event/all' = { $j.pagination.total -eq 8 }
     'event/view/1' = { $j.data.EventDate -and $j.data.StartTime -eq '09:00:00' }
     'event/all?branch_id=2&limit=2&page=2' = { $j.pagination.total -eq 4 -and $j.data.Count -eq 2 }
     'event/all?search=Workshop' = { $j.pagination.total -eq 2 }
     'group/all?name=Choir' = { $j.pagination.total -eq 2 -and $j.data[0].TotalMembers -eq 8 }
     'group/all?type_id=999' = { $j.pagination.total -eq 0 }
     'expense/all?fiscal_year_id=1' = { $j.pagination.total -eq 16 }
     'expense/stats?fiscal_year_id=1' = { $j.data.approved_total -eq 3210 }
     'finance/budget-vs-actual/1' = { $j.data.totals.budget -eq 24000 -and $j.data.totals.actual -eq 3210 }
     'finance/expense-summary/1' = { $j.data.totals.expenses -eq 3210 }
     'membershiptype/all' = { $j.data.Count -eq 3 }
     'membershiptype/all?name=Full' = { $j.pagination.total -eq 1 }
     'membershiptype/view/2' = { $j.data.MshipTypeName -eq 'Associate' }
     'member/all?search=Mensah' = { $j.pagination.total -eq 2 }
     'dashboard/overview' = { $j.data.finance.net_balance -eq 5085 -and $j.data.members.total -eq 32 }
     'contribution/all?fiscal_year_id=1' = { $j.pagination.total -eq 60 }
     'family/all' = { $j.pagination.total -eq 24 }
    }
    foreach($path in $cases.Keys){
      $j=Invoke-RestMethod -SkipHttpErrorCheck @opts ($base+$path) -Headers $headers -WebSession $web -StatusCodeVariable code
      if($code -eq 200 -and $j -isnot [string] -and (& $cases[$path])){"PASS $path"}else{"FAIL $path $code $($j.message)"; $failed++}
    }
    $refresh = Invoke-RestMethod @opts ($base+'auth/refresh') -WebSession $web -Method Post -ContentType application/json -Body '{}'
    if (!$refresh.data.access_token -or 'reports.super_admin' -notin $refresh.data.user.permissions) {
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
