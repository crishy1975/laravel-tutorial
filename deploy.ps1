# PFAD: deploy.ps1  (Hauptordner von uschiWeb, neben deploy-start.bat und deploy-passwords.env)
<#
.SYNOPSIS
    Laravel Deploy Script (IONOS + Hostinger, Multi-Account)
.DESCRIPTION
    0. Prueft die Dateien am PC (PHP-Fehler, vertauschte oder falsch abgelegte Dateien)
    1. Prueft die Verbindung (3 Versuche), vorher wird am Server nichts veraendert
    2. Laedt die Dateien per SFTP hoch
    3. Composer, Migration, Cache, Routen, artisan up
    4. Ruft die Website auf und zeigt am Ende gross FERTIG, FEHLER oder ABGEBROCHEN
.PARAMETER DryRun
    Nur die Dateien am PC pruefen, keine Verbindung zum Server
.PARAMETER Account
    1 = Resch GmbH (IONOS), 2 = Resch KG, 3 = Sandbox, 4 = Alle
.EXAMPLE
    .\deploy.ps1
    .\deploy.ps1 -Account 1
    .\deploy.ps1 -DryRun -Account 1
#>

param(
    [switch]$DryRun,
    [int]$Account = 0
)

# ==============================================================================
#  PASSWOERTER AUS EXTERNER DATEI LADEN (deploy-passwords.env)
#  Datei muss im selben Ordner liegen und in .gitignore stehen!
# ==============================================================================

$PasswordFile = Join-Path $PSScriptRoot "deploy-passwords.env"
if (-not (Test-Path $PasswordFile)) {
    Write-Host "[FEHLER] Passwort-Datei nicht gefunden: $PasswordFile" -ForegroundColor Red
    Write-Host ""
    Write-Host "Erstelle die Datei 'deploy-passwords.env' mit folgendem Inhalt:" -ForegroundColor Yellow
    Write-Host '  set PW_su935318=DEIN_PASSWORT' -ForegroundColor Gray
    Write-Host '  set PW_u854179217=DEIN_PASSWORT' -ForegroundColor Gray
    Write-Host ""
    Read-Host "Druecke Enter zum Beenden"
    exit 1
}

$Passwords = @{}
Get-Content $PasswordFile | ForEach-Object {
    if ($_ -match '^\s*set\s+PW_(\S+?)=(.+)$') {
        $Passwords[$Matches[1]] = $Matches[2].Trim()
    }
}

# ==============================================================================
#  KONFIGURATION - ALLE KONTEN
# ==============================================================================

# REMOTE_PATH   = Pfad fuer SFTP-Upload
# SHELL_PATH    = Pfad fuer SSH-Befehle (bei IONOS verschieden, da SFTP "/" = Webspace-Wurzel)
# PHP           = PHP-CLI auf dem Server
# COMPOSER      = Composer-Aufruf auf dem Server ($P = PHP)
# COMPOSER_PHAR = $true -> composer.phar wird bei Bedarf automatisch in ~ installiert
$Accounts = @{
    1 = @{
        Name          = "Resch GmbH (IONOS)"
        SFTP_HOST     = "access-5021443468.webspace-host.com"
        SFTP_USER     = "su935318"
        SFTP_PORT     = 22
        REMOTE_PATH   = "/uschiweb"
        SHELL_PATH    = "~/uschiweb"
        PHP           = "php8.4"
        COMPOSER      = '$P ~/composer.phar'
        COMPOSER_PHAR = $true
        WEBSITE_URL   = "https://uschiweb.it"
        Color         = "Green"
    }
    2 = @{
        Name          = "Resch KG"
        SFTP_HOST     = "212.1.209.26"
        SFTP_USER     = "u854179217"
        SFTP_PORT     = 65002
        REMOTE_PATH   = "/home/u854179217/domains/christianresch.esy.es/public_html/martin"
        SHELL_PATH    = "/home/u854179217/domains/christianresch.esy.es/public_html/martin"
        PHP           = "php"
        COMPOSER      = "composer"
        COMPOSER_PHAR = $false
        WEBSITE_URL   = "https://dimgrey-mole-730711.hostingersite.com/martin"
        Color         = "Yellow"
    }
    3 = @{
        Name          = "Sandbox (Test)"
        SFTP_HOST     = "212.1.209.26"
        SFTP_USER     = "u854179217"
        SFTP_PORT     = 65002
        REMOTE_PATH   = "/home/u854179217/domains/christianresch.esy.es/public_html/sandbox"
        SHELL_PATH    = "/home/u854179217/domains/christianresch.esy.es/public_html/sandbox"
        PHP           = "php"
        COMPOSER      = "composer"
        COMPOSER_PHAR = $false
        WEBSITE_URL   = "https://dimgrey-mole-730711.hostingersite.com/sandbox"
        Color         = "Cyan"
    }
}

$LocalPath  = $PSScriptRoot
$WinScpPath = "C:\Program Files (x86)\WinSCP\WinSCP.com"

$Versuche   = 3     # so oft wird die Verbindung versucht
$Pause      = 15    # Sekunden zwischen zwei Versuchen

# ==============================================================================
#  ORDNER DIE SYNCHRONISIERT WERDEN
# ==============================================================================

# Mask "|cache/" = Ordner "cache" auslassen: der lokale Laravel-Cache gehoert nicht auf den Server
$SyncFolders = @(
    @{ Local = "app";                  Remote = "app";                  Delete = $true  }
    @{ Local = "bootstrap";            Remote = "bootstrap";            Delete = $false; Mask = "|cache/" }
    @{ Local = "config";               Remote = "config";               Delete = $true  }
    @{ Local = "database\migrations";  Remote = "database/migrations";  Delete = $false }
    @{ Local = "database\seeders";     Remote = "database/seeders";     Delete = $false }
    @{ Local = "resources";            Remote = "resources";            Delete = $true  }
    @{ Local = "routes";               Remote = "routes";               Delete = $true  }
    @{ Local = "public\css";           Remote = "public/css";           Delete = $true  }
    @{ Local = "public\js";            Remote = "public/js";            Delete = $true  }
    @{ Local = "public\build";         Remote = "public/build";         Delete = $true  }
    @{ Local = "public\images";        Remote = "public/images";        Delete = $false }
)

$SyncFiles = @("composer.json", "composer.lock")

# Falsch geschriebene Dateien, die am Server vor dem Hochladen weg muessen
$VorherLoeschen = @("app/Http/Controllers/Rechnungcontroller.php")

# ==============================================================================
#  ANZEIGE
# ==============================================================================

function Show-Header([string]$Text) {
    Write-Host ""
    Write-Host ("=" * 70) -ForegroundColor Cyan
    Write-Host "  $Text" -ForegroundColor Cyan
    Write-Host ("=" * 70) -ForegroundColor Cyan
    Write-Host ""
}
function Show-Success([string]$Text) { Write-Host "[OK] $Text" -ForegroundColor Green }
function Show-Err([string]$Text)     { Write-Host "[FEHLER] $Text" -ForegroundColor Red }
function Show-Warning([string]$Text) { Write-Host "[WARNUNG] $Text" -ForegroundColor Yellow }
function Show-Info([string]$Text)    { Write-Host "[INFO] $Text" -ForegroundColor Cyan }

function Show-Banner([string]$Titel, [string[]]$Zeilen, [string]$Farbe) {
    Write-Host ""
    Write-Host (" " * 70) -BackgroundColor $Farbe
    Write-Host ("   " + $Titel).PadRight(70) -BackgroundColor $Farbe -ForegroundColor White
    Write-Host (" " * 70) -BackgroundColor $Farbe
    foreach ($z in $Zeilen) { Write-Host "   $z" -ForegroundColor White }
    Write-Host ""
}

function Show-AccountMenu {
    Write-Host ""
    Write-Host "  Waehle das Ziel-Konto:" -ForegroundColor White
    Write-Host ""
    Write-Host "  === PRODUKTION ===" -ForegroundColor White
    Write-Host "    [1] Resch GmbH    (uschiweb.it - IONOS)" -ForegroundColor Green
    Write-Host "    [2] Resch KG      (hostingersite.com/martin)" -ForegroundColor Yellow
    Write-Host ""
    Write-Host "  === TEST ===" -ForegroundColor White
    Write-Host "    [3] Sandbox       (hostingersite.com/sandbox)" -ForegroundColor Cyan
    Write-Host ""
    Write-Host "  === MEHRFACH ===" -ForegroundColor White
    Write-Host "    [4] ALLE Konten (1+2+3)" -ForegroundColor Magenta
    Write-Host ""
    Write-Host "    [0] Abbrechen" -ForegroundColor Gray
    Write-Host ""
    do {
        $choice = Read-Host "  Auswahl (0-4)"
    } while ($choice -notmatch '^[01234]$')
    return [int]$choice
}

# ==============================================================================
#  SCHRITT 0: DATEIEN AM PC PRUEFEN
# ==============================================================================

# Liest alle PHP-Dateien in einem einzigen PHP-Aufruf ein und meldet Syntaxfehler
$PhpPruefCode = @'
<?php
$root = $argv[1];
$n = 0; $fehler = 0;
foreach (array_slice($argv, 2) as $ordner) {
    $pfad = $root . DIRECTORY_SEPARATOR . $ordner;
    if (!is_dir($pfad)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pfad, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $datei) {
        $p = str_replace('\\', '/', $datei->getPathname());
        if (!str_ends_with($p, '.php') || str_ends_with($p, '.blade.php') || str_contains($p, '/bootstrap/cache/')) { continue; }
        $n++;
        try {
            token_get_all(file_get_contents($datei->getPathname()), TOKEN_PARSE);
        } catch (ParseError $e) {
            $fehler++;
            echo 'FEHLER|' . substr($p, strlen($root) + 1) . ', Zeile ' . $e->getLine() . ': ' . $e->getMessage() . PHP_EOL;
        }
    }
}
echo 'ANZAHL|' . $n . PHP_EOL;
'@

function Test-LocalFiles {
    Show-Header "SCHRITT 0: Dateien am PC pruefen"

    $fehler = @()
    $warnungen = @()

    # Ohne diese Dateien waere es der falsche Ordner, und "-delete" wuerde am Server alles loeschen
    foreach ($pflicht in "artisan", "composer.json", "app\Models", "config\app.php", "routes\web.php", "resources\views") {
        if (-not (Test-Path (Join-Path $LocalPath $pflicht))) { $fehler += "$pflicht fehlt - falscher Ordner?" }
    }

    foreach ($ordner in "app", "bootstrap", "config", "routes", "database\migrations", "database\seeders") {
        $basis = Join-Path $LocalPath $ordner
        if (-not (Test-Path $basis)) { continue }

        foreach ($datei in Get-ChildItem -Path $basis -Recurse -File -Filter "*.php") {
            $rel = $datei.FullName.Substring($LocalPath.Length + 1).Replace("\", "/")
            if ($rel -like "bootstrap/cache/*") { continue }

            if ($datei.Name -like "*.blade.php") {
                $fehler += "$rel - Blade-Datei am falschen Platz, sie gehoert nach resources/views"
                continue
            }

            $inhalt = [System.IO.File]::ReadAllText($datei.FullName)
            if (-not $inhalt.TrimStart().StartsWith("<?php")) {
                $fehler += "$rel - beginnt nicht mit <?php (Inhalt einer anderen Datei?)"
                continue
            }

            $namespace = ""
            if ($inhalt -match '(?m)^\s*(?:<\?php\s+)?namespace\s+([\w\\]+)\s*[;{]') { $namespace = $Matches[1] }

            if ($ordner -eq "config") {
                if ($namespace -ne "") {
                    $fehler += "$rel - enthaelt eine Klasse ($namespace) und keine Einstellungen"
                } elseif ($inhalt -notmatch '(?m)^\s*(?:<\?php\s+)?return\b') {
                    $fehler += "$rel - enthaelt kein 'return'"
                }
            }

            if ($ordner -eq "app" -and $namespace -ne "") {
                $teile = $rel.Split("/")
                $soll = (@("App") + @($teile | Select-Object -Skip 1 | Select-Object -SkipLast 1)) -join "\"
                # Am Server zaehlt Gross- und Kleinschreibung: Dateiname und Klasse muessen genau gleich sein
                $klassen = @([regex]::Matches($inhalt, '(?m)^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)') | ForEach-Object { $_.Groups[1].Value })
                if ($klassen.Count -gt 0 -and $klassen -cnotcontains $datei.BaseName) {
                    if ($klassen -contains $datei.BaseName) {
                        $fehler += "$rel - Gross-/Kleinschreibung: die Klasse heisst $($klassen -join ', '), die Datei muss genau so heissen"
                    } else {
                        $warnungen += "$rel - enthaelt die Klasse $($klassen -join ', '), nicht $($datei.BaseName)"
                    }
                }
                if ($namespace -cne $soll) {
                    $warnungen += "$rel - Namespace ist $namespace, nach dem Ordner waere es $soll"
                }
            }
        }
    }

    $views = Join-Path $LocalPath "resources\views"
    if (Test-Path $views) {
        foreach ($datei in Get-ChildItem -Path $views -Recurse -File -Filter "*.php") {
            $inhalt = [System.IO.File]::ReadAllText($datei.FullName)
            if ($inhalt -match '(?m)^\s*namespace\s+App\\') {
                $rel = $datei.FullName.Substring($LocalPath.Length + 1).Replace("\", "/")
                $fehler += "$rel - enthaelt eine PHP-Klasse und keine Ansicht (Dateien vertauscht?)"
            }
        }
    }

    # Syntaxpruefung mit dem PHP am PC
    $php = Get-Command php -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($php) {
        $pruefDatei = Join-Path $env:TEMP ("deploy_pruefung_" + [guid]::NewGuid().ToString("N") + ".php")
        try {
            [System.IO.File]::WriteAllText($pruefDatei, $PhpPruefCode)
            $ausgabe = & $php.Source $pruefDatei $LocalPath app bootstrap config routes database/migrations database/seeders resources/lang 2>&1
        } finally {
            Remove-Item $pruefDatei -Force -ErrorAction SilentlyContinue
        }
        $anzahl = $null
        foreach ($zeile in $ausgabe) {
            $z = "$zeile"
            if ($z.StartsWith("FEHLER|")) { $fehler += $z.Substring(7) }
            if ($z.StartsWith("ANZAHL|")) { $anzahl = $z.Substring(7) }
        }
        if ($null -eq $anzahl) {
            $warnungen += "Die Syntaxpruefung ist nicht durchgelaufen: $($ausgabe | Select-Object -First 1)"
        } else {
            Show-Info "$anzahl PHP-Dateien auf Syntaxfehler geprueft"
        }
    } else {
        $warnungen += "PHP am PC nicht gefunden, die Syntaxpruefung entfaellt"
    }

    foreach ($w in $warnungen) { Show-Warning $w }
    foreach ($f in $fehler)    { Show-Err $f }

    if ($fehler.Count -gt 0) { return $false }
    Show-Success "Dateien am PC in Ordnung"
    return $true
}

# ==============================================================================
#  WINSCP
# ==============================================================================

# "acceptnew": Schluessel eines neuen Servers einmal speichern, danach muss er gleich bleiben.
function Get-HostKeyOption {
    $exe = [System.IO.Path]::ChangeExtension($WinScpPath, ".exe")
    if (Test-Path $exe) {
        $v = (Get-Item $exe).VersionInfo
        $version = New-Object System.Version($v.FileMajorPart, $v.FileMinorPart, $v.FileBuildPart)
        if ($version.Major -gt 0 -and $version -lt (New-Object System.Version(5, 19, 5))) {
            Show-Warning "WinSCP $version ist alt, der Server-Schluessel wird nicht geprueft. Bitte aktualisieren: https://winscp.net"
            return "*"
        }
    }
    return "acceptnew"
}

function Get-OpenLine([hashtable]$Cfg, [int]$Timeout) {
    $pw = $Passwords[$Cfg.SFTP_USER]
    return "open sftp://$($Cfg.SFTP_USER):$pw@$($Cfg.SFTP_HOST):$($Cfg.SFTP_PORT) -hostkey=`"$HostKeyOption`" -timeout=$Timeout"
}

# Fuehrt WinSCP-Befehle aus. Das Script mit dem Passwort wird danach immer geloescht.
function Invoke-WinScp([hashtable]$Cfg, [string[]]$Befehle, [string]$Name, [int]$Timeout = 60, [switch]$Leise) {
    $scriptPfad = Join-Path $env:TEMP ("deploy_" + [guid]::NewGuid().ToString("N") + ".txt")
    $logPfad    = Join-Path $env:TEMP "winscp_$Name.log"
    $leisePfad  = "$scriptPfad.out"
    Remove-Item $logPfad -Force -ErrorAction SilentlyContinue

    $zeilen = @("option batch abort", "option confirm off", (Get-OpenLine $Cfg $Timeout)) + $Befehle + @("close", "exit")
    $start = @{
        FilePath     = $WinScpPath
        ArgumentList = "/script=`"$scriptPfad`" /log=`"$logPfad`""
        NoNewWindow  = $true
        Wait         = $true
        PassThru     = $true
    }
    if ($Leise) { $start.RedirectStandardOutput = $leisePfad }

    try {
        $zeilen | Out-File -FilePath $scriptPfad -Encoding ASCII
        $process = Start-Process @start
        $code = $process.ExitCode
    } finally {
        Remove-Item $scriptPfad, $leisePfad -Force -ErrorAction SilentlyContinue
    }

    $log = ""
    if (Test-Path $logPfad) { $log = [string](Get-Content $logPfad -Raw) }
    return @{ Ok = ($code -eq 0); Log = $log; LogPfad = $logPfad }
}

# Laeuft in einer Subshell ( ... ), damit WinSCP danach nicht versucht,
# ins Shell-Verzeichnis zu wechseln (bei IONOS ist SFTP ein anderer Pfad als SSH).
function New-ShellCall([hashtable]$Cfg, [string]$Body) {
    return "call ( P=$($Cfg.PHP); cd $($Cfg.SHELL_PATH) || exit 1; $Body ) 2>&1"
}

# Fuehrt Server-Befehle aus und holt danach die Ergebnis-Datei.
# Liefert "OK", "OK+Fehler1+Fehler2" oder "" (Verbindung abgebrochen, Ergebnis unbekannt)
function Invoke-MitErgebnis([hashtable]$Cfg, [string]$Body, [string]$Name, [int]$Timeout) {
    $ordner = Join-Path $env:TEMP ("deploy_ergebnis_" + [guid]::NewGuid().ToString("N"))
    New-Item -ItemType Directory -Path $ordner | Out-Null
    try {
        $r = Invoke-WinScp $Cfg @(
            (New-ShellCall $Cfg ("rm -f storage/framework/deploy-ergebnis.txt; " + $Body))
            "get -transfer=binary `"$($Cfg.REMOTE_PATH)/storage/framework/deploy-ergebnis.txt`" `"$ordner\`""
        ) $Name $Timeout
        $datei = Join-Path $ordner "deploy-ergebnis.txt"
        if ($r.Ok -and (Test-Path $datei)) { return ([string](Get-Content $datei -Raw)).Trim() }
        return ""
    } finally {
        Remove-Item $ordner -Recurse -Force -ErrorAction SilentlyContinue
    }
}

# ==============================================================================
#  SCHRITT 1: VERBINDUNG PRUEFEN (veraendert am Server nichts)
# ==============================================================================

function Test-Connection-Server([hashtable]$Cfg) {
    Show-Header "SCHRITT 1: Verbindung pruefen"
    Write-Host "  Server:  $($Cfg.SFTP_HOST)" -ForegroundColor White
    Write-Host "  User:    $($Cfg.SFTP_USER)" -ForegroundColor White
    Write-Host ""

    for ($i = 1; $i -le $Versuche; $i++) {
        $r = Invoke-WinScp $Cfg @("call echo VERBUNDEN") "verbindung" 20 -Leise
        if ($r.Ok) {
            Show-Success "Verbindung steht"
            return ""
        }
        if ($r.Log -match '(?i)host key.{0,40}(does not match|not verified|wasn.t verified)|POTENTIAL SECURITY BREACH') {
            return "Der Schluessel des Servers hat sich geaendert. Bitte beim Anbieter nachfragen, bevor du weitermachst."
        }
        if ($r.Log -match '(?i)access denied') {
            return "Der Server lehnt die Anmeldung ab. Passwort in deploy-passwords.env pruefen."
        }
        if ($i -lt $Versuche) {
            Show-Warning "Versuch $i von $Versuche fehlgeschlagen, naechster Versuch in $Pause Sekunden..."
            Start-Sleep -Seconds $Pause
        }
    }
    return "Der Server antwortet nicht ($Versuche Versuche). Spaeter nochmals probieren. Log: $($r.LogPfad)"
}

# ==============================================================================
#  SCHRITT 2: HOCHLADEN
# ==============================================================================

function Send-Project([hashtable]$Cfg) {
    Show-Header "SCHRITT 2: Projekt hochladen"

    $sp = $Cfg.SHELL_PATH
    $befehle = @()

    # Remote-Ordner erstellen (inkl. storage-Struktur, die nicht synchronisiert wird)
    $dirs = @("storage/app/public", "storage/framework/cache/data", "storage/framework/sessions", "storage/framework/views", "storage/logs", "bootstrap/cache")
    foreach ($folder in $SyncFolders) {
        if (Test-Path (Join-Path $LocalPath $folder.Local)) { $dirs += $folder.Remote }
    }
    $befehle += "call ( mkdir -p $(($dirs | ForEach-Object { "$sp/$_" }) -join ' ') ) 2>&1 || true"

    # Wartungsmodus (falls das Projekt schon lauffaehig ist)
    $befehle += (New-ShellCall $Cfg 'test -f vendor/autoload.php && $P artisan down') + " || true"

    foreach ($alt in $VorherLoeschen) { $befehle += (New-ShellCall $Cfg "rm -f $alt") + " || true" }

    foreach ($folder in $SyncFolders) {
        $lokal = Join-Path $LocalPath $folder.Local
        if (-not (Test-Path $lokal)) { continue }
        $optionen = ""
        if ($folder.Delete) { $optionen += " -delete" }
        if ($folder.Mask)   { $optionen += " -filemask=`"$($folder.Mask)`"" }
        $befehle += "echo Synchronisiere $($folder.Remote)/..."
        $befehle += "synchronize remote$optionen `"$lokal`" `"$($Cfg.REMOTE_PATH)/$($folder.Remote)`""
    }
    foreach ($file in $SyncFiles) {
        $lokal = Join-Path $LocalPath $file
        if (Test-Path $lokal) {
            $befehle += "echo Lade $file..."
            $befehle += "put `"$lokal`" `"$($Cfg.REMOTE_PATH)/`""
        }
    }

    # Bricht die Verbindung mittendrin ab, wird einmal wiederholt (es fehlt dann nur der Rest)
    for ($i = 1; $i -le 2; $i++) {
        $r = Invoke-WinScp $Cfg $befehle "upload" 60
        if ($r.Ok) {
            Show-Success "Projekt-Dateien hochgeladen"
            return $true
        }
        if ($i -eq 1) {
            Show-Warning "Upload unterbrochen, zweiter Versuch in $Pause Sekunden..."
            Start-Sleep -Seconds $Pause
        }
    }
    Show-Err "Upload fehlgeschlagen. Log: $($r.LogPfad)"
    return $false
}

# ==============================================================================
#  SCHRITT 3: SERVER-BEFEHLE
#  Alles mit ";" getrennt: "artisan up" laeuft immer, auch wenn vorher etwas scheitert.
#  Was scheitert, wird in F gesammelt und am Ende gemeldet.
# ==============================================================================

$ServerBefehle = @(
    "F="
    "echo '=== Composer Install ==='"
    '@COMPOSER@ install --no-dev --optimize-autoloader --no-interaction || F=$F+Composer'
    "echo '=== Migrationen ==='"
    '$P artisan migrate --force || F=$F+Migration'
    "echo '=== Cache und Routen ==='"
    '$P artisan optimize:clear || F=$F+Cache'
    '$P artisan optimize || F=$F+Cache'
    '$P artisan route:clear'
    '$P artisan route:cache || F=$F+Routen'
    "echo '=== Ansichten pruefen ==='"
    '$P artisan view:cache || F=$F+Ansichten'
    '$P -r ''foreach(array_slice($argv,1) as $f){$s=file_get_contents($f);try{token_get_all($s,TOKEN_PARSE);}catch(ParseError $e){echo $e->getMessage(),PHP_EOL,substr($s,-160),PHP_EOL;$x=1;}}exit(isset($x)?1:0);'' storage/framework/views/*.php || F=$F+Blade-Syntax'
    "echo '=== Berechtigungen ==='"
    'chmod -R 775 storage bootstrap/cache || true'
    "echo '=== Wartungsmodus aus ==='"
    '$P artisan up || F=$F+Wartungsmodus'
    # WinSCP meldet einen gescheiterten Befehl nicht zuverlaessig, darum steht das Ergebnis in einer Datei
    'echo OK$F > storage/framework/deploy-ergebnis.txt'
    'echo "=== Ergebnis: OK$F ==="'
) -join "; "

function Invoke-ServerCommands([hashtable]$Cfg) {
    Show-Header "SCHRITT 3: Composer, Migration, Cache, Server hochfahren"

    $body = $ServerBefehle.Replace("@COMPOSER@", $Cfg.COMPOSER)
    if ($Cfg.COMPOSER_PHAR) {
        # composer.phar bei Bedarf installieren (IONOS hat kein globales composer)
        $body = 'test -f ~/composer.phar || curl -sS https://getcomposer.org/installer | $P -- --install-dir=$HOME; ' + $body
    }

    $ergebnis = Invoke-MitErgebnis $Cfg $body "server" 600
    if ($ergebnis -eq "OK") {
        Show-Success "Server-Befehle ohne Fehler"
        return ""
    }

    $was = "Verbindung unterbrochen"
    if ($ergebnis -like "OK+*") { $was = $ergebnis.Substring(3).Replace("+", ", ") }
    Show-Err "Fehler bei: $was"
    Restore-Server $Cfg
    return "Fehler bei: $was (Einzelheiten weiter oben unter Schritt 3)"
}

# Sicherheit: Server hochfahren und Routen neu erstellen, egal was vorher passiert ist
function Restore-Server([hashtable]$Cfg) {
    Write-Host ""
    Show-Info "Stelle sicher, dass der Server online ist..."
    for ($i = 1; $i -le $Versuche; $i++) {
        $r = Invoke-MitErgebnis $Cfg '$P artisan route:clear; $P artisan route:cache; $P artisan up && echo OK > storage/framework/deploy-ergebnis.txt' "hochfahren" 60
        if ($r -eq "OK") {
            Show-Success "Wartungsmodus ist aus"
            return
        }
        if ($i -lt $Versuche) { Start-Sleep -Seconds $Pause }
    }
    Show-Err "Der Server konnte nicht hochgefahren werden! Per SSH ausfuehren:"
    Write-Host "  cd $($Cfg.SHELL_PATH)" -ForegroundColor Yellow
    Write-Host "  $($Cfg.PHP) artisan up" -ForegroundColor Yellow
}

# ==============================================================================
#  SCHRITT 4: WEBSITE AUFRUFEN
# ==============================================================================

function Test-Website([hashtable]$Cfg) {
    Show-Header "SCHRITT 4: Website pruefen"
    $url = "$($Cfg.WEBSITE_URL)/login"
    $status = 0
    for ($i = 1; $i -le 3; $i++) {
        $status = 0
        try {
            $status = [int](Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 20).StatusCode
        } catch {
            if ($_.Exception.Response) { $status = [int]$_.Exception.Response.StatusCode }
        }
        if ($status -eq 200) {
            Show-Success "$url laeuft"
            return ""
        }
        if ($i -lt 3) { Start-Sleep -Seconds 5 }
    }
    $text = "Die Website antwortet mit Fehler $status"
    if ($status -eq 0)   { $text = "Die Website ist nicht erreichbar" }
    if ($status -eq 503) { $text = "Die Website ist noch im Wartungsmodus (503)" }
    if ($status -eq 500) { $text = "Die Website zeigt Fehler 500, Grund per SSH: tail -50 storage/logs/laravel.log" }
    Show-Err $text
    return $text
}

function Show-SSHInfo([hashtable]$Cfg) {
    $sshCmd = "ssh -p $($Cfg.SFTP_PORT) $($Cfg.SFTP_USER)@$($Cfg.SFTP_HOST)"
    Write-Host ""
    Write-Host "  SSH:  $sshCmd" -ForegroundColor Yellow
    Write-Host "        cd $($Cfg.SHELL_PATH)" -ForegroundColor Gray
    Write-Host "        PHP: $($Cfg.PHP)" -ForegroundColor Gray
    try {
        $sshCmd | Set-Clipboard -ErrorAction Stop
        Show-Info "SSH-Befehl in Zwischenablage kopiert"
    } catch { }
}

# ==============================================================================
#  EIN KONTO DEPLOYEN -> liefert Status und Hinweise fuer die Schlussmeldung
# ==============================================================================

function Deploy-ToAccount([hashtable]$Cfg) {
    Show-Header "DEPLOYMENT: $($Cfg.Name)"

    if (-not $Passwords.ContainsKey($Cfg.SFTP_USER)) {
        return @{ Status = "ABGEBROCHEN"; Hinweise = @("Kein Passwort fuer $($Cfg.SFTP_USER) in deploy-passwords.env") }
    }

    $grund = Test-Connection-Server $Cfg
    if ($grund -ne "") {
        return @{ Status = "ABGEBROCHEN"; Hinweise = @($grund) }
    }

    if (-not (Send-Project $Cfg)) {
        Restore-Server $Cfg
        $hinweise = @("Der Upload ist abgebrochen, vielleicht sind nur einige Dateien oben.", "Bitte das Deploy nochmals starten.")
        $web = Test-Website $Cfg
        if ($web -ne "") { $hinweise += $web }
        return @{ Status = "FEHLER"; Hinweise = $hinweise }
    }

    $hinweise = @()
    $server = Invoke-ServerCommands $Cfg
    if ($server -ne "") { $hinweise += $server }
    $web = Test-Website $Cfg
    if ($web -ne "") { $hinweise += $web }
    Show-SSHInfo $Cfg

    if ($hinweise.Count -gt 0) { return @{ Status = "FEHLER"; Hinweise = $hinweise } }
    return @{ Status = "FERTIG"; Hinweise = @() }
}

# ==============================================================================
#  START
# ==============================================================================

try { Clear-Host } catch { }
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
$ProgressPreference = "SilentlyContinue"

Show-Header "LARAVEL DEPLOYMENT - IONOS / HOSTINGER"
Write-Host "  Lokaler Pfad:  $LocalPath" -ForegroundColor White

if (-not (Test-Path $WinScpPath)) {
    Show-Err "WinSCP nicht gefunden: $WinScpPath"
    Write-Host "Bitte WinSCP installieren: https://winscp.net/eng/download.php"
    Read-Host "Druecke Enter zum Beenden"
    exit 1
}

# Konto-Auswahl (einzige Frage)
if ($Account -eq 0) { $Account = Show-AccountMenu }
if ($Account -eq 0) {
    Write-Host "Abgebrochen."
    exit 0
}

$startTime = Get-Date
$ergebnisse = @()

if (-not (Test-LocalFiles)) {
    $ergebnisse += @{ Name = "Pruefung am PC"; Url = ""; Status = "ABGEBROCHEN"; Hinweise = @("Fehler in den Dateien, siehe oben.") }
} elseif ($DryRun) {
    Show-Info "DRY-RUN: keine Verbindung zum Server, nichts hochgeladen"
} else {
    $HostKeyOption = Get-HostKeyOption
    foreach ($id in 1, 2, 3) {
        if ($Account -eq $id -or $Account -eq 4) {
            $e = Deploy-ToAccount $Accounts[$id]
            $ergebnisse += @{ Name = $Accounts[$id].Name; Url = $Accounts[$id].WEBSITE_URL; Status = $e.Status; Hinweise = $e.Hinweise }
        }
    }
}

# ==============================================================================
#  SCHLUSSMELDUNG
# ==============================================================================

$duration = (Get-Date) - $startTime
$alleOk = $true
foreach ($e in $ergebnisse) {
    switch ($e.Status) {
        "FERTIG"      { Show-Banner "FERTIG - $($e.Name)" @($e.Url) "DarkGreen" }
        "FEHLER"      { $alleOk = $false; Show-Banner "FEHLER - $($e.Name)" $e.Hinweise "DarkRed" }
        "ABGEBROCHEN" { $alleOk = $false; Show-Banner "ABGEBROCHEN, NICHTS HOCHGELADEN - $($e.Name)" $e.Hinweise "DarkRed" }
    }
}

Write-Host "  Dauer: $([int][math]::Floor($duration.TotalMinutes)) Min $($duration.Seconds) Sek" -ForegroundColor Gray
Write-Host ""
Read-Host "Druecke Enter zum Beenden"
if (-not $alleOk) { exit 1 }
