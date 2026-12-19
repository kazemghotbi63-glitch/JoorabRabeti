param([string]$Project = 'D:\projects\jorabr')
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$ref = 'dc89197ab9757b3341517bd885f20ed00848b0fb'
$branch = 'feature/sadad-only-checkout-mainline-20261216'
$files = @('public/payment.php','public/payment-callback.php','app/services/SadadGatewayService.php','public/assets/css/payment-sadad.css','database/093_sadad_gateway_transactions.sql')
$php = 'C:\xampp\php\php.exe'
if (!(Test-Path $php)) { $php = (Get-Command php -ErrorAction Stop).Source }
Set-Location -LiteralPath $Project
$remote = git remote get-url origin
if ($LASTEXITCODE -ne 0 -or $remote -notmatch 'kazemghotbi63-glitch/JoorabRabeti(\.git)?$') { throw 'Unexpected Git repository.' }
git fetch origin $branch
if ($LASTEXITCODE -ne 0) { throw 'Git fetch failed.' }
$tmp = Join-Path ([IO.Path]::GetTempPath()) ('sadad-' + [guid]::NewGuid())
New-Item -ItemType Directory $tmp | Out-Null
try {
  $archive = Join-Path $tmp 'source.zip'
  git archive --format=zip --output=$archive $ref -- $files
  if ($LASTEXITCODE -ne 0) { throw 'Cannot export pinned payment files.' }
  $stage = Join-Path $tmp 'stage'
  Expand-Archive -LiteralPath $archive -DestinationPath $stage
  $p = Join-Path $stage 'public/payment.php'
  $s = [IO.File]::ReadAllText($p)
  $old = '<div class="payment-sadad-card <?= $sadadConfigured ? ''is-available'' : ''is-disabled'' ?>">'
  $new = '<button type="submit" form="sadadPaymentForm" class="payment-sadad-card <?= $sadadConfigured ? ''is-available'' : ''is-disabled'' ?>" <?= $sadadConfigured ? '''' : ''disabled'' ?>>'
  if (!$s.Contains($old)) { throw 'Payment card anchor missing.' }
  $s = $s.Replace($old,$new)
  $pattern = '(?s)(<span class="payment-sadad-selected"[^>]*>.*?</span>\s*)</div>'
  if ([regex]::Matches($s,$pattern).Count -ne 1) { throw 'Payment card closing anchor missing.' }
  $s = [regex]::Replace($s,$pattern,'$1</button>')
  $s = $s.Replace('<form method="post" class="payment-form payment-sadad-form">','<form id="sadadPaymentForm" method="post" class="payment-form payment-sadad-form">')
  $s = $s.Replace('Part 2.2.jpg','sadad.webp').Replace('Part 2.3.jpg','shaparak.webp')
  [IO.File]::WriteAllText($p,$s,$utf8)
  $p = Join-Path $stage 'public/payment-callback.php'
  $s = [IO.File]::ReadAllText($p).Replace('json_encode($_POST, JSON_UNESCAPED_UNICODE)','json_encode($callbackEvidence, JSON_UNESCAPED_UNICODE)')
  [IO.File]::WriteAllText($p,$s,$utf8)
  $p = Join-Path $stage 'public/assets/css/payment-sadad.css'
  [IO.File]::AppendAllText($p,"`nbutton.payment-sadad-card { width:100%; text-align:start; font:inherit; }`nbutton.payment-sadad-card.is-available { cursor:pointer; }`nbutton.payment-sadad-card:focus-visible { outline:2px solid #6b4a2f; outline-offset:3px; }`n",$utf8)
  foreach ($f in $files) { if ($f.EndsWith('.php')) { & $php -l (Join-Path $stage $f); if ($LASTEXITCODE -ne 0) { throw "PHP lint failed: $f" } } }
  $logos = @('public/Image/sadad.webp','public/Image/shaparak.webp')
  foreach ($f in $logos) { $dest=Join-Path $stage $f; New-Item -ItemType Directory -Force (Split-Path $dest) | Out-Null; Copy-Item -LiteralPath (Join-Path $PSScriptRoot $f) -Destination $dest }
  $backup = Join-Path (Split-Path $Project -Parent) ('jorabr-sadad-backup-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
  foreach ($f in ($files+$logos)) { $dest=Join-Path $Project $f; if(Test-Path -LiteralPath $dest){ $b=Join-Path $backup $f; New-Item -ItemType Directory -Force (Split-Path $b) | Out-Null; Copy-Item -LiteralPath $dest -Destination $b } }
  foreach ($f in ($files+$logos)) { $dest=Join-Path $Project $f; New-Item -ItemType Directory -Force (Split-Path $dest) | Out-Null; Copy-Item -LiteralPath (Join-Path $stage $f) -Destination $dest -Force }
  Write-Host "Installed payment files. Backup: $backup"
  Write-Host 'No commit, push, database migration or credential changes were made.'
} finally { Remove-Item -LiteralPath $tmp -Recurse -Force }
