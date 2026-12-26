# PFAD: sicherung.ps1  (Hauptordner von uschiWeb, neben deploy.ps1 und deploy-passwords.env)
<#
.SYNOPSIS
    Sicherung und Wiederherstellung fuer uschiWeb (Resch GmbH, Resch KG, Sandbox)
.DESCRIPTION
    Sichern:          Datenbank + ganze App (Programm, .env, hochgeladene Dokumente) auf diesen PC.
                      Am Server wird dabei nichts veraendert.
    Wiederherstellen: spielt eine Sicherung zurueck. Vorher wird der jetzige Stand automatisch gesichert.
    Testkopie:        spielt eine Sicherung von GmbH oder KG in die Sandbox ein.
    Sandbox leeren:   loescht dort Kunden, Rechnungen, Dokumente usw. Benutzer und Vorlagen bleiben.
.PARAMETER OhneVorsicherung
    Nur im Notfall: Wiederherstellen oder Leeren, obwohl sich der jetzige Stand nicht mehr sichern laesst
.EXAMPLE
    .\sicherung.ps1
#>

param([switch]$OhneVorsicherung)

$WinScpPath = "C:\Program Files (x86)\WinSCP\WinSCP.com"

# Ausserhalb des Projekts, damit Kundendaten nie in Git oder auf den Server kommen
$Ablage = Join-Path (Split-Path $PSScriptRoot -Parent) "uschiweb-sicherungen"

$Versuche = 3
$Pause    = 15
$Dateien  = @("info.txt", "zeilen.txt", "datenbank.sql.gz", "app.tar.gz", "pruefsummen.txt")

# Diese Tabellen bleiben beim Leeren der Sandbox erhalten (falls es sie gibt), alle anderen werden geleert
$SandboxBehalten = @(
    "migrations", "users", "textvorschlaege", "strassen_mappings", "gemeinden",
    "fattura_profile", "fattura_profiles", "preis_aufschlaege"
)

# SFTP_* = Pfad fuer Uebertragung, SHELL_* = Pfad fuer Befehle (bei IONOS verschieden)
# *_TEMP = Arbeitsordner am Server, ausserhalb der Website
$Konten = @{
    1 = @{
        Name = "Resch GmbH (IONOS)"; Kurz = "resch-gmbh"
        Host = "access-5021443468.webspace-host.com"; User = "su935318"; Port = 22; PHP = "php8.4"
        ShellApp = "~/uschiweb"; SftpTemp = "/uschiweb-sicherung"; ShellTemp = "~/uschiweb-sicherung"
        Url = "https://uschiweb.it"; Farbe = "Green"
    }
    2 = @{
        Name = "Resch KG"; Kurz = "resch-kg"
        Host = "212.1.209.26"; User = "u854179217"; Port = 65002; PHP = "php"
        ShellApp  = "/home/u854179217/domains/christianresch.esy.es/public_html/martin"
        SftpTemp  = "/home/u854179217/uschiweb-sicherung"; ShellTemp = "/home/u854179217/uschiweb-sicherung"
        Url = "https://dimgrey-mole-730711.hostingersite.com/martin"; Farbe = "Yellow"
    }
    3 = @{
        Name = "Sandbox (Test)"; Kurz = "sandbox"
        Host = "212.1.209.26"; User = "u854179217"; Port = 65002; PHP = "php"
        ShellApp  = "/home/u854179217/domains/christianresch.esy.es/public_html/sandbox"
        SftpTemp  = "/home/u854179217/uschiweb-sicherung"; ShellTemp = "/home/u854179217/uschiweb-sicherung"
        Url = "https://dimgrey-mole-730711.hostingersite.com/sandbox"; Farbe = "Cyan"
    }
}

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

function Read-Zahl([string]$Frage, [int]$Max) {
    do { $a = (Read-Host "  $Frage (0-$Max)").Trim() } while ($a -notmatch '^\d{1,4}$' -or [int]$a -gt $Max)
    return [int]$a
}

function Exit-Script([int]$Code) {
    Read-Host "Druecke Enter zum Beenden"
    exit $Code
}

# ==============================================================================
#  WINSCP
# ==============================================================================

# Fuehrt WinSCP-Befehle aus. Das Script mit dem Passwort wird danach immer geloescht.
function Invoke-WinScp([hashtable]$K, [string[]]$Befehle, [string]$Name, [int]$Timeout = 60, [switch]$Leise) {
    $scriptPfad = Join-Path $env:TEMP ("sicherung_" + [guid]::NewGuid().ToString("N") + ".txt")
    $logPfad    = Join-Path $env:TEMP "winscp_sicherung_$Name.log"
    $leisePfad  = "$scriptPfad.out"
    Remove-Item $logPfad -Force -ErrorAction SilentlyContinue

    $open = "open sftp://$($K.User):$($Passwords[$K.User])@$($K.Host):$($K.Port) -hostkey=`"acceptnew`" -timeout=$Timeout"
    $zeilen = @("option batch abort", "option confirm off", $open) + $Befehle + @("close", "exit")
    $start = @{
        FilePath     = $WinScpPath
        ArgumentList = "/script=`"$scriptPfad`" /log=`"$logPfad`""
        NoNewWindow  = $true
        Wait         = $true
        PassThru     = $true
    }
    if ($Leise) { $start.RedirectStandardOutput = $leisePfad }
    try {
        # Standard-Kodierung von Windows, damit Umlaute in lokalen Pfaden stimmen
        $zeilen | Out-File -FilePath $scriptPfad -Encoding Default
        $code = (Start-Process @start).ExitCode
    } finally {
        Remove-Item $scriptPfad, $leisePfad -Force -ErrorAction SilentlyContinue
    }
    $log = ""
    if (Test-Path $logPfad) { $log = [string](Get-Content $logPfad -Raw) }
    return @{ Ok = ($code -eq 0); Log = $log; LogPfad = $logPfad }
}

# Mit Wiederholung. Liefert "" oder den Grund.
function Invoke-Mehrmals([hashtable]$K, [string[]]$Befehle, [string]$Name, [int]$Timeout = 60, [switch]$Leise) {
    for ($i = 1; $i -le $Versuche; $i++) {
        $r = Invoke-WinScp $K $Befehle $Name $Timeout -Leise:$Leise
        if ($r.Ok) { return "" }
        if ($r.Log -match '(?i)host key.{0,40}(does not match|not verified|wasn.t verified)|POTENTIAL SECURITY BREACH') {
            return "Der Schluessel des Servers hat sich geaendert. Bitte beim Anbieter nachfragen."
        }
        if ($r.Log -match '(?i)access denied|zugriff verweigert') { return "Der Server lehnt die Anmeldung ab. Passwort in deploy-passwords.env pruefen." }
        if ($i -lt $Versuche) {
            Show-Warning "Verbindung unterbrochen, naechster Versuch in $Pause Sekunden..."
            Start-Sleep -Seconds $Pause
        }
    }
    return "Der Server antwortet nicht. Log: $($r.LogPfad)"
}

# Startet server.sh und holt danach ende.txt. WinSCP meldet einen gescheiterten Befehl nicht
# zuverlaessig, darum zaehlt nur diese Datei. Liefert "" oder den Grund.
function Invoke-ServerSkript([hashtable]$K, [string]$Id, [string]$Argumente, [string]$Name) {
    $ordner = Join-Path $env:TEMP ("sicherung_ergebnis_" + [guid]::NewGuid().ToString("N"))
    New-Item -ItemType Directory -Path $ordner | Out-Null
    try {
        $grund = Invoke-Mehrmals $K @(
            "call ( bash $($K.ShellTemp)/$Id/server.sh start $($K.ShellApp) $($K.PHP) $Argumente ) 2>&1"
            "get -transfer=binary `"$($K.SftpTemp)/$Id/ende.txt`" `"$ordner\`""
        ) $Name 120
        if ($grund -ne "") { return $grund }
        $text = ([string](Get-Content (Join-Path $ordner "ende.txt") -Raw)).Trim()
        if ($text -like "OK*") { return "" }
        return ($text -replace '^FEHLER: ', '')
    } finally {
        Remove-Item $ordner -Recurse -Force -ErrorAction SilentlyContinue
    }
}

function Write-ServerDatei([string]$Pfad, [string]$Inhalt) {
    [System.IO.File]::WriteAllText($Pfad, $Inhalt.Replace("`r`n", "`n") + "`n", (New-Object System.Text.UTF8Encoding($false)))
}

# Arbeitsordner am Server anlegen und die Hilfsdateien hochladen
function Initialize-Server([hashtable]$K, [string]$Id) {
    $lokal = Join-Path $env:TEMP "uschiweb_$Id"
    New-Item -ItemType Directory -Path $lokal -Force | Out-Null
    $sh = Join-Path $lokal "server.sh"; $php = Join-Path $lokal "server.php"; $ht = Join-Path $lokal ".htaccess"
    Write-ServerDatei $sh $ServerSh
    Write-ServerDatei $php $ServerPhp
    Write-ServerDatei $ht "Require all denied"
    $t = "$($K.ShellTemp)/$Id"
    $r = Invoke-Mehrmals $K @(
        "call ( umask 077; mkdir -p $t ) 2>&1"
        "put -transfer=binary `"$ht`" `"$($K.SftpTemp)/`""
        "put -transfer=binary `"$sh`" `"$($K.SftpTemp)/$Id/`""
        "put -transfer=binary `"$php`" `"$($K.SftpTemp)/$Id/`""
    ) "vorbereiten" 30 -Leise
    Remove-Item $lokal -Recurse -Force -ErrorAction SilentlyContinue
    return $r
}

function Remove-ServerOrdner([hashtable]$K, [string]$Id) {
    $r = Invoke-Mehrmals $K @("call ( rm -rf $($K.ShellTemp)/$Id ) 2>&1") "aufraeumen" 120 -Leise
    if ($r -ne "") { Show-Warning "Der Ordner $($K.ShellTemp)/$Id am Server liess sich nicht loeschen. Bitte von Hand loeschen, er enthaelt Kundendaten." }
}

# Prueft eine Sicherung am PC gegen die Pruefsummen vom Server
function Test-Sicherung([string]$Ordner) {
    foreach ($d in $Dateien) { if (-not (Test-Path (Join-Path $Ordner $d))) { return $false } }
    $n = 0
    foreach ($zeile in Get-Content (Join-Path $Ordner "pruefsummen.txt")) {
        if ($zeile -notmatch '^([0-9a-f]{64})\s+\*?(\S+)$') { continue }
        $soll = $Matches[1]; $datei = Join-Path $Ordner $Matches[2]
        if ((Get-FileHash $datei -Algorithm SHA256).Hash -ne $soll) { return $false }
        $n++
    }
    return ($n -eq 4)
}

# ==============================================================================
#  SICHERN  -> liefert Status, Ordner, Hinweis
# ==============================================================================

function Backup-Konto([hashtable]$K, [string]$Zusatz = "") {
    Show-Header "SICHERN: $($K.Name)"
    if (-not $Passwords.ContainsKey($K.User)) { return @{ Ok = $false; Hinweis = "Kein Passwort fuer $($K.User) in deploy-passwords.env" } }

    $id = "$($K.Kurz)_$(Get-Date -Format 'yyyy-MM-dd_HHmmss')$Zusatz"
    $grund = Initialize-Server $K $id
    if ($grund -ne "") { return @{ Ok = $false; Hinweis = $grund } }
    Show-Success "Verbindung steht"

    $grund = Invoke-ServerSkript $K $id "0 sichern" "sichern"
    if ($grund -ne "") {
        Remove-ServerOrdner $K $id
        return @{ Ok = $false; Hinweis = $grund }
    }

    Write-Host ""
    Write-Host "  Lade die Sicherung auf den PC..." -ForegroundColor Yellow
    $teil = Join-Path $Ablage "$id.unvollstaendig"
    New-Item -ItemType Directory -Path $teil -Force | Out-Null
    $befehle = $Dateien | ForEach-Object { "get -transfer=binary `"$($K.SftpTemp)/$id/$_`" `"$teil\`"" }
    $grund = Invoke-Mehrmals $K $befehle "holen" 120
    if ($grund -eq "" -and -not (Test-Sicherung $teil)) { $grund = "Die Dateien am PC stimmen nicht mit dem Server ueberein" }
    if ($grund -ne "") {
        Remove-Item $teil -Recurse -Force -ErrorAction SilentlyContinue
        Remove-ServerOrdner $K $id
        return @{ Ok = $false; Hinweis = $grund }
    }
    Rename-Item $teil $id
    Show-Success "Sicherung geprueft"
    Remove-ServerOrdner $K $id
    return @{ Ok = $true; Ordner = (Join-Path $Ablage $id); Id = $id }
}

# ==============================================================================
#  WIEDERHERSTELLEN
# ==============================================================================

function Get-Sicherungen([hashtable]$K) {
    if (-not (Test-Path $Ablage)) { return @() }
    return @(Get-ChildItem $Ablage -Directory | Where-Object { $_.Name -like "$($K.Kurz)_*" -and $_.Name -notlike "*.unvollstaendig" } |
        Sort-Object Name -Descending)
}

function Select-Sicherung([hashtable]$K) {
    $liste = @(Get-Sicherungen $K)
    if ($liste.Count -eq 0) { Show-Warning "Von $($K.Name) gibt es noch keine Sicherung."; return $null }
    Write-Host ""
    Write-Host "  Sicherungen von $($K.Name), die neueste zuerst:" -ForegroundColor White
    Write-Host ""
    for ($i = 0; $i -lt $liste.Count; $i++) {
        $mb = [math]::Round((Get-ChildItem $liste[$i].FullName -File | Measure-Object Length -Sum).Sum / 1MB, 1)
        Write-Host "    [$($i + 1)] $($liste[$i].Name.Substring($K.Kurz.Length + 1))   ($mb MB)"
    }
    Write-Host "    [0] Abbrechen" -ForegroundColor Gray
    Write-Host ""
    $w = Read-Zahl "Welche Sicherung" $liste.Count
    if ($w -eq 0) { return $null }
    return $liste[$w - 1]
}

function Restore-Konto([hashtable]$Quelle, [hashtable]$Ziel, $Sicherung) {
    $kreuz = 0
    if ($Quelle.Kurz -ne $Ziel.Kurz) { $kreuz = 1 }

    if (-not $Passwords.ContainsKey($Ziel.User)) { return @{ Ok = $false; Hinweis = @("Kein Passwort fuer $($Ziel.User) in deploy-passwords.env") } }
    if (-not (Test-Sicherung $Sicherung.FullName)) { return @{ Ok = $false; Hinweis = @("Die Sicherung am PC ist beschaedigt. Es wurde nichts veraendert.") } }

    Write-Host ""
    Write-Host "  Sicherung: $($Sicherung.Name)" -ForegroundColor White
    Write-Host "  Ziel:      $($Ziel.Name)   $($Ziel.Url)" -ForegroundColor $Ziel.Farbe
    Write-Host ""
    Show-Warning "Datenbank, Programm und Dokumente am Ziel werden durch die Sicherung ersetzt."
    Write-Host "  Alles, was dort seither eingetragen wurde, ist danach nicht mehr da."
    Write-Host "  Der jetzige Stand wird vorher automatisch gesichert. Die .env am Ziel bleibt."
    Write-Host ""
    if ((Read-Host "  Zum Bestaetigen den Namen eintippen: $($Ziel.Kurz)").Trim() -ne $Ziel.Kurz) {
        return @{ Ok = $false; Hinweis = @("Nicht bestaetigt. Es wurde nichts veraendert.") }
    }

    $vorher = ""
    if ($OhneVorsicherung) {
        Show-Warning "Der jetzige Stand wird NICHT auf den PC gesichert (-OhneVorsicherung)"
    } else {
        $v = Backup-Konto $Ziel "_vor-wiederherstellung"
        if (-not $v.Ok) {
            return @{ Ok = $false; Hinweis = @("Der jetzige Stand liess sich nicht sichern: $($v.Hinweis)", "Es wurde nichts veraendert.", "Im Notfall: sicherung.ps1 -OhneVorsicherung") }
        }
        $vorher = $v.Id
    }

    Show-Header "WIEDERHERSTELLEN: $($Ziel.Name)"
    $id = "zurueck_$($Ziel.Kurz)_$(Get-Date -Format 'yyyy-MM-dd_HHmmss')"
    $grund = Initialize-Server $Ziel $id
    if ($grund -eq "") {
        Write-Host "  Lade die Sicherung hoch..." -ForegroundColor Yellow
        $befehle = $Dateien | ForEach-Object { "put -transfer=binary `"$(Join-Path $Sicherung.FullName $_)`" `"$($Ziel.SftpTemp)/$id/`"" }
        $grund = Invoke-Mehrmals $Ziel $befehle "hochladen" 120
    }
    if ($grund -ne "") { return @{ Ok = $false; Hinweis = @($grund, "Es wurde nichts veraendert.") } }

    $grund = Invoke-ServerSkript $Ziel $id "$kreuz zurueck" "zurueck"
    if ($grund -match "Es wurde nichts veraendert|Der alte Stand ist wieder da") {
        Remove-ServerOrdner $Ziel $id
        return @{ Ok = $false; Hinweis = @($grund) }
    }
    if ($grund -ne "") {
        $h = @($grund, "Arbeitsordner am Server, bitte noch nicht loeschen: $($Ziel.ShellTemp)/$id")
        if ($vorher -ne "") { $h += "Stand von vorher am PC: $vorher" }
        return @{ Ok = $false; Hinweis = $h }
    }

    $web = Test-Website $Ziel
    $h = @()
    if ($vorher -ne "") { $h += "Stand von vorher am PC: $vorher" }
    if ($web -like "DNS:*") { $h = @($web) + $h }
    elseif ($web -ne "") {
        $h = @($web, "Die Daten sind eingespielt, der alte Stand liegt noch in $($Ziel.ShellTemp)/$id") + $h
        return @{ Ok = $false; Hinweis = $h }
    }
    Remove-ServerOrdner $Ziel $id
    return @{ Ok = $true; Hinweis = $h }
}

# ==============================================================================
#  SANDBOX LEEREN (nur Konto 3, der Server prueft den Ordner nochmals)
# ==============================================================================

function Clear-Sandbox {
    $K = $Konten[3]
    if (-not $Passwords.ContainsKey($K.User)) { return @{ Ok = $false; Hinweis = @("Kein Passwort fuer $($K.User) in deploy-passwords.env") } }

    Write-Host ""
    Write-Host "  Ziel: $($K.Name)   $($K.Url)" -ForegroundColor $K.Farbe
    Write-Host ""
    Show-Warning "Kunden, Gebaeude, Rechnungen, Firmendaten und Dokumente in der Sandbox werden geloescht."
    Write-Host "  Benutzer, Textvorschlaege und Vorlagen bleiben. Resch GmbH und Resch KG sind nicht betroffen."
    Write-Host "  Der jetzige Stand der Sandbox wird vorher automatisch gesichert."
    Write-Host ""
    if ((Read-Host "  Zum Bestaetigen den Namen eintippen: sandbox").Trim() -ne "sandbox") {
        return @{ Ok = $false; Hinweis = @("Nicht bestaetigt. Es wurde nichts veraendert.") }
    }

    $h = @()
    if (-not $OhneVorsicherung) {
        $v = Backup-Konto $K "_vor-leeren"
        if (-not $v.Ok) { return @{ Ok = $false; Hinweis = @("Die Sandbox liess sich nicht sichern: $($v.Hinweis)", "Es wurde nichts veraendert.", "Ohne Sicherung: sicherung.ps1 -OhneVorsicherung") } }
        $h += "Stand von vorher am PC: $($v.Id)"
    }

    Show-Header "SANDBOX LEEREN"
    $id = "leeren_sandbox_$(Get-Date -Format 'yyyy-MM-dd_HHmmss')"
    $grund = Initialize-Server $K $id
    if ($grund -ne "") { return @{ Ok = $false; Hinweis = @($grund, "Es wurde nichts veraendert.") } }
    $grund = Invoke-ServerSkript $K $id "$($SandboxBehalten -join ',') raeumen" "leeren"
    Remove-ServerOrdner $K $id
    if ($grund -ne "") { return @{ Ok = $false; Hinweis = @($grund) + $h } }
    $web = Test-Website $K
    if ($web -like "DNS:*") { $h = @($web) + $h }
    elseif ($web -ne "") { return @{ Ok = $false; Hinweis = @("Die Sandbox ist leer, aber: $web") + $h } }
    return @{ Ok = $true; Hinweis = $h }
}

function Test-Website([hashtable]$K) {
    $url = "$($K.Url)/login"
    # Ist die Adresse selbst nicht erreichbar, liegt es am Domain-Anbieter und nicht an der Installation
    $domain = ([uri]$url).Host
    try { [void][System.Net.Dns]::GetHostAddresses($domain) }
    catch { return "DNS: Die Adresse $domain ist im Internet zurzeit nicht zu finden, die Website liess sich nicht pruefen" }
    for ($i = 1; $i -le 3; $i++) {
        $status = 0
        try { $status = [int](Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 20).StatusCode }
        catch { if ($_.Exception.Response) { $status = [int]$_.Exception.Response.StatusCode } }
        if ($status -eq 200) { Show-Success "$url laeuft"; return "" }
        if ($i -lt 3) { Start-Sleep -Seconds 5 }
    }
    return "Die Website $url antwortet nicht richtig (Status $status)"
}

# ==============================================================================
#  DATEIEN FUER DEN SERVER (werden hochgeladen und danach geloescht)
# ==============================================================================

$ServerPhp = @'
<?php
// Hilfsskript am Server: liest die .env, zaehlt oder leert Tabellen. Wird von sicherung.ps1 hochgeladen.
[$_, $modus, $app] = $argv;
$env = [];
foreach (preg_split('/\r?\n/', (string) @file_get_contents("$app/.env")) as $z) {
    if (!preg_match('/^\s*(?:export\s+)?([A-Z0-9_]+)\s*=\s*(.*)$/', $z, $m)) { continue; }
    $w = trim($m[2]);
    if ($w !== '' && $w[0] === '"' && preg_match('/^"((?:[^"\\\\]|\\\\.)*)"/', $w, $t)) { $w = stripslashes($t[1]); }
    elseif ($w !== '' && $w[0] === "'" && preg_match("/^'([^']*)'/", $w, $t)) { $w = $t[1]; }
    else { $w = trim(preg_replace('/(^|\s+)#.*$/', '', $w)); }
    $env[$m[1]] = $w;
}
$art = $env['DB_CONNECTION'] ?? 'mysql';
if (!in_array($art, ['mysql', 'mariadb'], true)) { fwrite(STDERR, "Datenbank-Typ $art wird nicht unterstuetzt\n"); exit(1); }
$db = $env['DB_DATABASE'] ?? ''; $user = $env['DB_USERNAME'] ?? ''; $pw = $env['DB_PASSWORD'] ?? '';
$host = $env['DB_HOST'] ?? '127.0.0.1'; $port = $env['DB_PORT'] ?? '3306'; $socket = $env['DB_SOCKET'] ?? '';
if ($db === '' || $user === '') { fwrite(STDERR, "DB_DATABASE oder DB_USERNAME fehlt in der .env\n"); exit(1); }

if ($modus === 'cnf') {
    $q = fn ($s) => '"' . addcslashes($s, "\\\"") . '"';
    $c = "[client]\nuser=" . $q($user) . "\npassword=" . $q($pw) . "\n";
    $c .= $socket !== '' ? 'socket=' . $q($socket) . "\n" : 'host=' . $q($host) . "\nport=$port\n";
    file_put_contents($argv[3], $c);
    chmod($argv[3], 0600);
    exit;
}
if ($modus === 'name') { echo $db; exit; }
if ($modus === 'kennung') { echo "$host/$db"; exit; }

try {
    $dsn = $socket !== '' ? "mysql:unix_socket=$socket;dbname=$db" : "mysql:host=$host;port=$port;dbname=$db";
    $pdo = new PDO($dsn . ';charset=utf8mb4', $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $liste = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $name = fn ($t) => '`' . str_replace('`', '``', $t) . '`';
    if ($modus === 'zaehlen') {
        foreach ($liste as [$t, $typ]) {
            if ($typ === 'BASE TABLE') { echo $t, "\t", $pdo->query('SELECT COUNT(*) FROM ' . $name($t))->fetchColumn(), "\n"; }
        }
    }
    if ($modus === 'routinen') {
        echo $pdo->query('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()')->fetchColumn();
    }
    if ($modus === 'raeumen') {
        // Tabellen bleiben, nur ihr Inhalt wird geloescht
        $behalten = explode(',', $argv[3]);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $n = 0;
        foreach ($liste as [$t, $typ]) {
            if ($typ !== 'BASE TABLE') { continue; }
            if (in_array($t, $behalten, true)) {
                if ($t !== 'migrations') { echo "        bleibt: $t (", $pdo->query('SELECT COUNT(*) FROM ' . $name($t))->fetchColumn(), " Zeilen)\n"; }
                continue;
            }
            $pdo->exec('TRUNCATE TABLE ' . $name($t));
            $n++;
        }
        echo "        $n Tabellen geleert\n";
    }
    if ($modus === 'leeren') {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($liste as [$t, $typ]) { $pdo->exec(($typ === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ') . $name($t)); }
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Datenbank: ' . $e->getMessage() . "\n");
    exit(1);
}
'@

$ServerSh = @'
#!/bin/bash
# Laeuft am Server. Wird von sicherung.ps1 hochgeladen und danach wieder geloescht.
#   start  <sichern|zurueck|raeumen> ...   im Hintergrund starten und zuschauen
set -u; set -o pipefail; umask 077
HIER=$(cd "$(dirname "$0")" && pwd -P); cd "$HIER" || exit 1
WAS=$1; APP=$2; P=$3; KREUZ=${4:-0}
CNF=$HIER/zugang.cnf

ende() { echo "$1" > ende.tmp; mv ende.tmp ende.txt; }
fehler() { echo "FEHLER: $*"; ende "FEHLER: $*"; exit 1; }

if [ "$WAS" = start ]; then
    # Nach einem Verbindungsabbruch wird nur weiter zugeschaut, nichts doppelt gestartet
    PID=
    if [ ! -f prot.txt ]; then
        : > prot.txt
        nohup bash "$HIER/server.sh" "$5" "$APP" "$P" "$KREUZ" >> prot.txt 2>&1 < /dev/null &
        PID=$!
    fi
    n=0; still=0; t=0
    while :; do
        fertig=0; [ -f ende.txt ] && fertig=1
        z=$(wc -l < prot.txt)
        if [ "$z" -gt "$n" ]; then sed -n "$((n+1)),${z}p" prot.txt; n=$z; still=0; else still=$((still+1)); fi
        [ $fertig = 1 ] && break
        [ $((still % 8)) = 7 ] && echo "    ... laeuft noch"
        if [ -n "$PID" ] && ! kill -0 "$PID" 2>/dev/null; then
            sleep 1; [ -f ende.txt ] || fehler "Der Server hat den Vorgang vorzeitig beendet"
        fi
        t=$((t+1)); [ $t -gt 1800 ] && { echo "FEHLER: dauert laenger als eine Stunde"; exit 1; }
        sleep 2
    done
    grep -q '^OK' ende.txt; exit $?
fi

trap 'rm -f "$CNF"' EXIT
DUMP=$(command -v mysqldump || command -v mariadb-dump) || fehler "mysqldump gibt es am Server nicht"
CLIENT=$(command -v mysql || command -v mariadb) || fehler "mysql gibt es am Server nicht"

dump() { # <app fuer .env> <zieldatei>
    $P server.php cnf "$1" "$CNF" || return 1
    local opt="--single-transaction --quick --triggers --hex-blob --no-tablespaces --default-character-set=utf8mb4" hilfe r
    hilfe=$("$DUMP" --help 2>/dev/null)
    case "$hilfe" in *set-gtid-purged*) opt="$opt --set-gtid-purged=OFF";; esac
    case "$hilfe" in *column-statistics*) opt="$opt --column-statistics=0";; esac
    r=$($P server.php routinen "$1") || return 1
    [ "$r" = 0 ] || opt="$opt --routines"
    "$DUMP" --defaults-extra-file="$CNF" $opt "$($P server.php name "$1")" | gzip > "$2" || return 1
    gzip -dc "$2" | tail -c 400 | grep -q 'Dump completed' || { echo "Datenbank-Sicherung ist unvollstaendig"; return 1; }
}
einspielen() { # <app fuer .env> <datei>
    $P server.php cnf "$1" "$CNF" && $P server.php leeren "$1" || return 1
    # Ohne den alten Besitzer (DEFINER), sonst scheitern Ansichten und Trigger unter einem anderen Benutzer.
    # Nur an Zeilen, die keine Daten sind: Datenzeilen beginnen immer mit INSERT.
    gzip -dc "$2" | LC_ALL=C sed -E \
        -e '/^\/\*!50003 CREATE\*\/ /s/\/\*!500[0-9]+ DEFINER=`[^`]*`@`[^`]*` ?\*\/ //' \
        -e 's/^\/\*!50013 DEFINER=`[^`]*`@`[^`]*` /\/*!50013 /' \
        -e 's/^CREATE DEFINER=`[^`]*`@`[^`]*` /CREATE /' \
        | "$CLIENT" --defaults-extra-file="$CNF" --default-character-set=utf8mb4 "$($P server.php name "$1")"
}

if [ "$WAS" = sichern ]; then
    [ -f "$APP/artisan" ] || fehler "In $APP liegt kein Laravel-Projekt"
    [ -f "$APP/.env" ] || fehler "In $APP fehlt die .env"
    APP=$(cd "$APP" && pwd -P)
    echo "  [1/3] Datenbank sichern"
    $P server.php zaehlen "$APP" > zeilen.txt || fehler "Kein Zugriff auf die Datenbank"
    dump "$APP" datenbank.sql.gz || fehler "Datenbank-Sicherung fehlgeschlagen"
    soll=$(wc -l < zeilen.txt); ist=$(gzip -dc datenbank.sql.gz | grep -c '^CREATE TABLE ')
    [ "$soll" = "$ist" ] || fehler "Nur $ist von $soll Tabellen gesichert"
    echo "        $soll Tabellen, $(awk -F'\t' '{s+=$2} END {print s+0}' zeilen.txt) Zeilen"
    echo "  [2/3] App sichern (Programm, .env, Dokumente)"
    # Der Link auf die Dokumente wird beim Wiederherstellen neu angelegt, die Dokumente selbst sind dabei
    LINK=0; OHNE=
    if [ -L "$APP/public/storage" ]; then LINK=1; OHNE=--exclude=./public/storage; fi
    tar -czf app.tar.gz $OHNE --exclude='./node_modules' --exclude='./.git' --exclude='./bootstrap/cache/*.php' \
        --exclude='./storage/framework/cache/data/*' --exclude='./storage/framework/sessions/*' \
        --exclude='./storage/framework/views/*' --exclude='./storage/framework/down' --exclude='./storage/framework/maintenance.php' \
        --exclude='./storage/logs/*.log' -C "$APP" .
    c=$?; [ $c -le 1 ] || fehler "App-Sicherung fehlgeschlagen (Speicherplatz?)"
    tar -tzf app.tar.gz > inhalt.txt || fehler "App-Archiv ist beschaedigt"
    grep -qx './artisan' inhalt.txt && grep -qx './.env' inhalt.txt || fehler "App-Archiv ist unvollstaendig"
    echo "        $(grep -vc '/$' inhalt.txt) Dateien, $(du -h app.tar.gz | cut -f1)"
    echo "  [3/3] Pruefsummen"
    { echo "Datenbank=$($P server.php kennung "$APP")"; echo "Ordner=$APP"; echo "Link=$LINK"; echo "PHP=$($P -r 'echo PHP_VERSION;')"; echo "Zeit=$(date '+%Y-%m-%d %H:%M:%S')"; } > info.txt
    sha256sum datenbank.sql.gz app.tar.gz zeilen.txt info.txt > pruefsummen.txt || fehler "Pruefsummen"
    ende OK; exit 0
fi

if [ "$WAS" = raeumen ]; then
    # Mehrfach gesichert: nur im Ordner "sandbox" und nur mit eigener Datenbank
    [ -f "$APP/artisan" ] && [ -f "$APP/.env" ] || fehler "In $APP liegt kein Laravel-Projekt. Es wurde nichts veraendert."
    APP=$(cd "$APP" && pwd -P)
    [ "$(basename "$APP")" = sandbox ] || fehler "$APP ist nicht die Sandbox. Es wurde nichts veraendert."
    DB=$($P server.php kennung "$APP") || fehler "Die .env der Sandbox ist nicht lesbar. Es wurde nichts veraendert."
    for n in "$(dirname "$APP")"/*/.env; do
        n=$(dirname "$n"); [ "$n" = "$APP" ] && continue
        [ "$($P server.php kennung "$n" 2>/dev/null)" = "$DB" ] && fehler "Die Sandbox benutzt dieselbe Datenbank wie $(basename "$n"). Es wurde nichts veraendert."
    done
    (cd "$APP" && $P artisan down) >/dev/null 2>&1
    echo "  [1/3] Datenbank leeren"
    $P server.php raeumen "$APP" "$KREUZ" || { (cd "$APP" && $P artisan up) >/dev/null 2>&1; fehler "Datenbank liess sich nicht ganz leeren. Bitte nochmals starten."; }
    echo "  [2/3] Dokumente, Protokolle und Sitzungen loeschen"
    n=0
    for d in storage/app storage/import storage/logs storage/framework/sessions storage/framework/views storage/framework/cache; do
        [ -d "$APP/$d" ] && [ ! -L "$APP/$d" ] || continue
        n=$((n + $(find "$APP/$d" -type f ! -name .gitignore | wc -l)))
        find "$APP/$d" -type f ! -name .gitignore -delete || fehler "Dateien in $d lassen sich nicht loeschen"
    done
    find "$APP/storage/app" -mindepth 2 -type d -empty -delete
    echo "        $n Dateien geloescht"
    echo "  [3/3] Cache neu aufbauen, Wartungsmodus aus"
    umask 022; hinweis=
    ( cd "$APP" && $P artisan optimize:clear && $P artisan optimize && $P artisan route:cache ) > cache.txt 2>&1 || { tail -5 cache.txt; hinweis=1; }
    ( cd "$APP" && $P artisan up ) 2>&1 || hinweis=1
    [ -z "$hinweis" ] || fehler "Die Sandbox ist leer, aber der Cache liess sich nicht aufbauen"
    ende OK; exit 0
fi

# ---------------------------------------------------------------- zurueck
echo "  [1/5] Hochgeladene Sicherung pruefen"
sha256sum -c --quiet pruefsummen.txt || fehler "Die Sicherung ist beschaedigt angekommen. Es wurde nichts veraendert."
mkdir neu && tar -xpzf app.tar.gz -C neu || fehler "App-Archiv laesst sich nicht entpacken. Es wurde nichts veraendert."
[ -f neu/artisan ] || fehler "App-Archiv ist unvollstaendig. Es wurde nichts veraendert."

mkdir -p "$APP" || fehler "$APP laesst sich nicht anlegen"
APP=$(cd "$APP" && pwd -P)
if [ "$KREUZ" = 1 ]; then
    [ -f "$APP/.env" ] || fehler "Das Ziel hat keine .env. Es wurde nichts veraendert."
    if grep -qxF "Datenbank=$($P server.php kennung "$APP")" info.txt; then
        fehler "Beide Installationen benutzen dieselbe Datenbank. Es wurde nichts veraendert."
    fi
    # .htaccess gehoert zur Adresse der Installation, nicht zu den Daten
    for f in .htaccess public/.htaccess; do [ -f "$APP/$f" ] && cp -p "$APP/$f" "neu/$f"; done
fi
# Die .env am Ziel bleibt immer: dort steht der richtige Datenbank-Zugang
[ -f "$APP/.env" ] && cp -p "$APP/.env" neu/.env
rm -f neu/bootstrap/cache/*.php
(umask 022; mkdir -p neu/bootstrap/cache neu/storage/logs neu/storage/app/public neu/storage/framework/{cache/data,sessions,views})
# Der Link muss auf die eigenen Dokumente zeigen, nicht auf die einer anderen Installation
grep -qx 'Link=1' info.txt && ln -sfn "$APP/storage/app/public" neu/public/storage

echo "  [2/5] Jetzige Datenbank zur Sicherheit am Server ablegen"
dump neu vorher.sql.gz || fehler "Die jetzige Datenbank laesst sich nicht sichern. Es wurde nichts veraendert."

[ -f "$APP/vendor/autoload.php" ] && (cd "$APP" && $P artisan down) >/dev/null 2>&1

db_zurueck() {
    echo "  Fehler, der alte Stand der Datenbank wird wieder eingespielt"
    local e=neu; [ -f neu/.env ] || e=$APP
    if einspielen "$e" vorher.sql.gz; then echo "  Alter Stand der Datenbank ist wieder da"; ALT="Der alte Stand ist wieder da."
    else ALT="ACHTUNG: Auch der alte Stand liess sich nicht einspielen. Er liegt in $HIER/vorher.sql.gz"; fi
    [ -f "$APP/artisan" ] && (cd "$APP" && $P artisan up) >/dev/null 2>&1
}

echo "  [3/5] Datenbank wiederherstellen"
einspielen neu datenbank.sql.gz || { db_zurueck; fehler "Datenbank liess sich nicht wiederherstellen. $ALT"; }
$P server.php zaehlen neu > zeilen_neu.txt || { db_zurueck; fehler "Datenbank nicht lesbar. $ALT"; }
[ "$(cut -f1 zeilen.txt | sort)" = "$(cut -f1 zeilen_neu.txt | sort)" ] || { db_zurueck; fehler "Es fehlen Tabellen. $ALT"; }
echo "        $(wc -l < zeilen_neu.txt) Tabellen, $(awk -F'\t' '{s+=$2} END {print s+0}' zeilen_neu.txt) Zeilen"
sort zeilen.txt > z1.txt; sort zeilen_neu.txt > z2.txt
if diff z1.txt z2.txt > unterschied.txt; then echo "        Alle Tabellen haben gleich viele Zeilen wie in der Sicherung"
else
    echo "        Hinweis: $(grep -c '^>' unterschied.txt) Tabelle(n) mit anderer Zeilenzahl als bei der Zaehlung,"
    echo "        normal, wenn waehrend der Sicherung jemand gearbeitet hat: $(grep '^>' unterschied.txt | awk '{print $2}' | tr '\n' ' ')"
fi

echo "  [4/5] App austauschen"
mv "$APP" alt || { db_zurueck; fehler "App-Ordner laesst sich nicht austauschen. $ALT"; }
mv neu "$APP" || { rm -rf "$APP"; mv alt "$APP"; db_zurueck; fehler "App-Ordner laesst sich nicht austauschen. $ALT"; }

echo "  [5/5] Cache neu aufbauen, Wartungsmodus aus"
umask 022; hinweis=
( cd "$APP" && $P artisan optimize:clear && $P artisan optimize && $P artisan route:cache ) > cache.txt 2>&1 || { tail -5 cache.txt; hinweis=" mit Hinweis: der Cache liess sich nicht aufbauen"; }
( cd "$APP" && $P artisan up ) 2>&1 || hinweis=" mit Hinweis: artisan up ist gescheitert"
ende "OK$hinweis"
[ -z "$hinweis" ] || echo "  HINWEIS:$hinweis"
exit 0
'@

# ==============================================================================
#  START
# ==============================================================================

try { Clear-Host } catch { }
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
$ProgressPreference = "SilentlyContinue"

Show-Header "USCHIWEB - SICHERN UND WIEDERHERSTELLEN"

$PasswordFile = Join-Path $PSScriptRoot "deploy-passwords.env"
if (-not (Test-Path $PasswordFile)) { Show-Err "Passwort-Datei nicht gefunden: $PasswordFile"; Exit-Script 1 }
if (-not (Test-Path $WinScpPath))   { Show-Err "WinSCP nicht gefunden: $WinScpPath"; Exit-Script 1 }

$Passwords = @{}
Get-Content $PasswordFile | ForEach-Object {
    if ($_ -match '^\s*set\s+PW_(\S+?)=(.+)$') { $Passwords[$Matches[1]] = $Matches[2].Trim() }
}
New-Item -ItemType Directory -Path $Ablage -Force | Out-Null

Write-Host "  Sicherungen liegen in: $Ablage" -ForegroundColor White
Write-Host ""
Write-Host "    [1] Sichern" -ForegroundColor Green
Write-Host "    [2] Wiederherstellen" -ForegroundColor Yellow
Write-Host "    [3] Testkopie: GmbH oder KG in die Sandbox einspielen" -ForegroundColor Cyan
Write-Host "    [4] Sandbox leeren" -ForegroundColor Magenta
Write-Host "    [0] Beenden" -ForegroundColor Gray
Write-Host ""
$was = Read-Zahl "Was moechtest du tun" 4
if ($was -eq 0) { exit 0 }

if ($was -eq 4) {
    $r = Clear-Sandbox
    if ($r.Ok) { Show-Banner "SANDBOX GELEERT" (@($Konten[3].Url) + $r.Hinweis) "DarkGreen"; Exit-Script 0 }
    Show-Banner "SANDBOX NICHT GELEERT" $r.Hinweis "DarkRed"
    Exit-Script 1
}

Write-Host ""
Write-Host "    [1] Resch GmbH" -ForegroundColor Green
Write-Host "    [2] Resch KG" -ForegroundColor Yellow
$max = 2
if ($was -ne 3) { Write-Host "    [3] Sandbox" -ForegroundColor Cyan; $max = 3 }
if ($was -eq 1) { Write-Host "    [4] Alle drei" -ForegroundColor Magenta; $max = 4 }
Write-Host "    [0] Beenden" -ForegroundColor Gray
Write-Host ""
$konto = Read-Zahl "Welche Installation" $max
if ($konto -eq 0) { exit 0 }

$alleOk = $true
$startTime = Get-Date

if ($was -eq 1) {
    $ergebnisse = @()
    foreach ($nr in 1, 2, 3) {
        if ($konto -ne $nr -and $konto -ne 4) { continue }
        $r = Backup-Konto $Konten[$nr]
        $ergebnisse += @{ Name = $Konten[$nr].Name; R = $r }
    }
    foreach ($e in $ergebnisse) {
        if ($e.R.Ok) { Show-Banner "GESICHERT - $($e.Name)" @($e.R.Ordner) "DarkGreen" }
        else { $alleOk = $false; Show-Banner "NICHT GESICHERT - $($e.Name)" @($e.R.Hinweis) "DarkRed" }
    }
} else {
    $quelle = $Konten[$konto]
    $ziel = $quelle
    if ($was -eq 3) { $ziel = $Konten[3] }
    $s = Select-Sicherung $quelle
    if ($null -eq $s) { Exit-Script 0 }
    $r = Restore-Konto $quelle $ziel $s
    $alleOk = $r.Ok
    if ($r.Ok) {
        if ($was -eq 3) {
            $r.Hinweis = @("Achtung: In der Sandbox sind jetzt echte Kundendaten.", "Zuerst im Unternehmensprofil der Sandbox die SMTP-Daten entfernen,", "sonst gehen von dort echte Mails hinaus!") + $r.Hinweis
        }
        Show-Banner "WIEDERHERGESTELLT - $($ziel.Name)" (@($ziel.Url) + $r.Hinweis) "DarkGreen"
    } else {
        Show-Banner "NICHT WIEDERHERGESTELLT - $($ziel.Name)" $r.Hinweis "DarkRed"
    }
}

$dauer = (Get-Date) - $startTime
Write-Host "  Dauer: $([int][math]::Floor($dauer.TotalMinutes)) Min $($dauer.Seconds) Sek" -ForegroundColor Gray
Write-Host ""
if ($alleOk) { Exit-Script 0 } else { Exit-Script 1 }
