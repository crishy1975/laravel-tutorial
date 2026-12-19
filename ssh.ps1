# Pfad: (Projektordner, neben deploy.ps1)\ssh.ps1
<#
.SYNOPSIS
    SSH-Session oeffnen (IONOS + Hostinger)
.DESCRIPTION
    Passwort kommt aus deploy-passwords.env (wie bei deploy.ps1).
    Da ssh.exe kein Passwort von aussen annimmt, wird beim ersten Mal
    automatisch ein SSH-Schluessel erzeugt und per WinSCP (mit dem Passwort
    aus der env) auf dem Server eingetragen. Danach: Login ohne Passwort.

    Reihenfolge:
      1. Schluessel funktioniert schon      -> ssh
      2. Schluessel per WinSCP eintragen    -> ssh
      3. PuTTY plink vorhanden              -> plink -pw (Passwort aus env)
      4. Notloesung: ssh, Passwort in Zwischenablage (Rechtsklick = einfuegen)
.EXAMPLE
    .\ssh.ps1
    .\ssh.ps1 -Account 1
    .\ssh.ps1 -Account 2 -NeuerSchluessel
#>

param(
    [int]$Account = 0,
    [switch]$NeuerSchluessel   # Schluessel erneut auf dem Server eintragen
)

$Accounts = @{
    1 = @{
        Name        = "Resch GmbH (IONOS)"
        SFTP_HOST   = "access-5021443468.webspace-host.com"
        SFTP_USER   = "su935318"
        SFTP_PORT   = 22
        SHELL_PATH  = "~/uschiweb"
        PHP         = "php8.4"
        Color       = "Green"
    }
    2 = @{
        Name        = "Resch KG"
        SFTP_HOST   = "212.1.209.26"
        SFTP_USER   = "u854179217"
        SFTP_PORT   = 65002
        SHELL_PATH  = "/home/u854179217/domains/christianresch.esy.es/public_html/martin"
        PHP         = "php"
        Color       = "Yellow"
    }
    3 = @{
        Name        = "Sandbox (Test)"
        SFTP_HOST   = "212.1.209.26"
        SFTP_USER   = "u854179217"
        SFTP_PORT   = 65002
        SHELL_PATH  = "/home/u854179217/domains/christianresch.esy.es/public_html/sandbox"
        PHP         = "php"
        Color       = "Cyan"
    }
}

$WinSCPPath = "C:\Program Files (x86)\WinSCP\WinSCP.com"
$KeyPath    = Join-Path $env:USERPROFILE ".ssh\id_ed25519"

# ──────────────────────────────────────────────────────────────────────────
#  PASSWOERTER AUS deploy-passwords.env (gleiches Format wie deploy.ps1)
# ──────────────────────────────────────────────────────────────────────────
$Passwords = @{}
$PasswordFile = Join-Path $PSScriptRoot "deploy-passwords.env"
if (Test-Path $PasswordFile) {
    Get-Content $PasswordFile | ForEach-Object {
        if ($_ -match '^\s*set\s+PW_(\S+?)=(.+)$') {
            $Passwords[$Matches[1]] = $Matches[2].Trim()
        }
    }
} else {
    Write-Host "[WARNUNG] deploy-passwords.env nicht gefunden: $PasswordFile" -ForegroundColor Yellow
}

# ──────────────────────────────────────────────────────────────────────────
#  HILFSFUNKTIONEN
# ──────────────────────────────────────────────────────────────────────────

# Prueft ob Login per Schluessel ohne Passwort klappt
function Test-KeyLogin {
    param([hashtable]$Cfg)
    & ssh -p $Cfg.SFTP_PORT `
        -o BatchMode=yes `
        -o StrictHostKeyChecking=accept-new `
        -o ConnectTimeout=10 `
        "$($Cfg.SFTP_USER)@$($Cfg.SFTP_HOST)" "exit" 2>$null
    return ($LASTEXITCODE -eq 0)
}

# Erzeugt Schluessel (falls noch keiner da) und traegt ihn per WinSCP ein
function Install-Key {
    param([hashtable]$Cfg, [string]$Password)

    if (-not (Test-Path $WinSCPPath)) {
        Write-Host "  [INFO] WinSCP nicht gefunden - Schluessel kann nicht eingetragen werden." -ForegroundColor DarkGray
        return $false
    }

    $sshDir = Split-Path $KeyPath
    if (-not (Test-Path $sshDir)) { New-Item -ItemType Directory -Path $sshDir | Out-Null }

    if (-not (Test-Path $KeyPath)) {
        Write-Host "  Erzeuge SSH-Schluessel: $KeyPath" -ForegroundColor Yellow
        # Start-Process, damit die leere Passphrase (-N "") in PS 5.1 und 7 gleich ankommt
        Start-Process -FilePath "ssh-keygen" `
            -ArgumentList "-t ed25519 -f `"$KeyPath`" -N `"`" -q -C `"$env:USERNAME@$env:COMPUTERNAME`"" `
            -NoNewWindow -Wait
        if (-not (Test-Path "$KeyPath.pub")) {
            Write-Host "  [FEHLER] ssh-keygen fehlgeschlagen." -ForegroundColor Red
            return $false
        }
    }

    $pubKey = (Get-Content "$KeyPath.pub" -Raw).Trim()
    $keyBody = ($pubKey -split '\s+')[1]   # nur der Base64-Teil, fuer Duplikat-Pruefung

    Write-Host "  Trage Schluessel auf dem Server ein (per WinSCP, Passwort aus env)..." -ForegroundColor Yellow

    $script  = "option batch abort`n"
    $script += "option confirm off`n"
    $script += "open sftp://$($Cfg.SFTP_USER):$Password@$($Cfg.SFTP_HOST):$($Cfg.SFTP_PORT) -hostkey=*`n"
    $script += "call ( mkdir -p ~/.ssh && chmod 700 ~/.ssh && touch ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys && ( grep -qF '$keyBody' ~/.ssh/authorized_keys || echo '$pubKey' >> ~/.ssh/authorized_keys ) )`n"
    $script += "close`nexit`n"

    $scriptPath = Join-Path $env:TEMP "ssh_keyinstall.txt"
    $script | Out-File -FilePath $scriptPath -Encoding ASCII
    $p = Start-Process -FilePath $WinSCPPath -ArgumentList "/script=`"$scriptPath`"" -NoNewWindow -Wait -PassThru
    Remove-Item $scriptPath -Force -ErrorAction SilentlyContinue

    return ($p.ExitCode -eq 0)
}

function Find-Plink {
    $cmd = Get-Command plink.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    foreach ($p in @("C:\Program Files\PuTTY\plink.exe", "C:\Program Files (x86)\PuTTY\plink.exe")) {
        if (Test-Path $p) { return $p }
    }
    return $null
}

# ──────────────────────────────────────────────────────────────────────────
#  MENUE
# ──────────────────────────────────────────────────────────────────────────

Clear-Host
Write-Host ""
Write-Host ("=" * 50) -ForegroundColor Cyan
Write-Host "  SSH-SESSION - IONOS / HOSTINGER" -ForegroundColor Cyan
Write-Host ("=" * 50) -ForegroundColor Cyan
Write-Host ""

if ($Account -eq 0) {
    Write-Host "  [1] Resch GmbH    (uschiweb.it - IONOS)" -ForegroundColor Green
    Write-Host "  [2] Resch KG      (christianresch.esy.es/martin)" -ForegroundColor Yellow
    Write-Host "  [3] Sandbox       (christianresch.esy.es/sandbox)" -ForegroundColor Cyan
    Write-Host "  [0] Abbrechen" -ForegroundColor Gray
    Write-Host ""

    do {
        $Account = Read-Host "  Auswahl (0-3)"
    } while ($Account -notmatch '^[0123]$')
    $Account = [int]$Account
}

if ($Account -eq 0) { Write-Host "Abgebrochen."; exit 0 }

$Config   = $Accounts[$Account]
$php      = $Config.PHP
$password = $Passwords[$Config.SFTP_USER]

Write-Host ""
Write-Host "  Verbinde mit $($Config.Name)..." -ForegroundColor $Config.Color
Write-Host "  Ordner: $($Config.SHELL_PATH)  (wird automatisch geoeffnet)" -ForegroundColor Gray
Write-Host ""
Write-Host "  Nuetzliche Befehle:" -ForegroundColor White
Write-Host "    $php artisan tinker" -ForegroundColor Gray
Write-Host "    $php artisan migrate:status" -ForegroundColor Gray
Write-Host "    tail -f storage/logs/laravel.log" -ForegroundColor Gray
Write-Host "    $php artisan up / down" -ForegroundColor Gray
if ($php -ne "php") {
    Write-Host ""
    Write-Host "  (In dieser Session ist 'php' ein Alias fuer $php)" -ForegroundColor DarkGray
}
Write-Host ""

$sshTarget = "$($Config.SFTP_USER)@$($Config.SFTP_HOST)"
$remoteCmd = "cd $($Config.SHELL_PATH) && exec bash --rcfile <(cat ~/.bashrc 2>/dev/null; echo 'alias php=$php')"

# ──────────────────────────────────────────────────────────────────────────
#  1 + 2: Schluessel-Login (ggf. vorher einrichten)
# ──────────────────────────────────────────────────────────────────────────
$keyOk = (-not $NeuerSchluessel) -and (Test-KeyLogin -Cfg $Config)

if (-not $keyOk -and $password) {
    if (Install-Key -Cfg $Config -Password $password) {
        $keyOk = Test-KeyLogin -Cfg $Config
        if ($keyOk) {
            Write-Host "  [OK] Schluessel eingerichtet - ab jetzt ohne Passwort." -ForegroundColor Green
        } else {
            Write-Host "  [INFO] Schluessel eingetragen, Server akzeptiert ihn aber nicht." -ForegroundColor DarkGray
        }
    }
}

if ($keyOk) {
    ssh -p $Config.SFTP_PORT -o StrictHostKeyChecking=accept-new -t $sshTarget $remoteCmd
    exit $LASTEXITCODE
}

# ──────────────────────────────────────────────────────────────────────────
#  3: plink mit Passwort aus env
# ──────────────────────────────────────────────────────────────────────────
$plink = Find-Plink
if ($plink -and $password) {
    Write-Host "  Verbinde per plink (Passwort aus env)..." -ForegroundColor DarkGray
    & $plink -ssh -P $Config.SFTP_PORT -pw $password -t $sshTarget $remoteCmd
    exit $LASTEXITCODE
}

# ──────────────────────────────────────────────────────────────────────────
#  4: Notloesung - Passwort in Zwischenablage
# ──────────────────────────────────────────────────────────────────────────
if ($password) {
    $password | Set-Clipboard
    Write-Host "  Passwort ist in der Zwischenablage -> bei der Abfrage RECHTSKLICK + Enter." -ForegroundColor Yellow
    Write-Host ""
} else {
    Write-Host "  [WARNUNG] Kein Passwort fuer $($Config.SFTP_USER) in deploy-passwords.env" -ForegroundColor Yellow
}

ssh -p $Config.SFTP_PORT -o StrictHostKeyChecking=accept-new -t $sshTarget $remoteCmd

# Zwischenablage nach der Session wieder leeren
if ($password) { Set-Clipboard -Value " " }
