# Brother Fitness - instalador do sistema da recepção (Windows 10/11, 64 bits)
# Instala em C:\BrotherFitness: PHP, banco MariaDB, o sistema e dois serviços que iniciam com o Windows:
#   - painel local em http://localhost:8080 (funciona sem internet)
#   - sincronização com a nuvem e com o leitor facial iDFace
# Rodar de novo é seguro: mantém o banco e a configuração, só atualiza os arquivos.

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$Url   = '__URL__'
$Token = '__TOKEN__'
$Base  = 'C:\BrotherFitness'
$PhpVer = '8.3.14'
$MariaVer = '10.11.10'
$DbPort = 3307
$WebPort = 8080

function Step($msg) { Write-Host ''; Write-Host "==> $msg" -ForegroundColor Cyan }
function Download($urls, $out) {
    foreach ($u in @($urls)) {
        try { Write-Host "    baixando $u"; Invoke-WebRequest -Uri $u -OutFile $out -UseBasicParsing; return } catch { Write-Host "    falhou: $($_.Exception.Message)" -ForegroundColor Yellow }
    }
    throw "Não foi possível baixar $out"
}
function WriteUtf8($path, $text) { [IO.File]::WriteAllText($path, $text, (New-Object Text.UTF8Encoding $false)) }
function Sql($user, $pw, $sql) {
    # Manda o SQL pela entrada padrão (evita problemas de aspas do PowerShell)
    $ErrorActionPreference = 'Continue'
    $args2 = @("-u$user", '-h127.0.0.1', "-P$DbPort")
    if ($pw) { $args2 += "-p$pw" }
    $sql | & "$Base\mariadb\bin\mariadb.exe" @args2 2>&1 | ForEach-Object { Write-Host "    $_" }
    return ($LASTEXITCODE -eq 0)
}
function WaitDb() {
    for ($i = 0; $i -lt 30; $i++) {
        try { $c = New-Object Net.Sockets.TcpClient('127.0.0.1', $DbPort); $c.Close(); return } catch { Start-Sleep -Seconds 1 }
    }
    throw 'O banco de dados (MariaDB) não iniciou.'
}
function UserSql($dbPw) {
    return "CREATE DATABASE IF NOT EXISTS brotherfitness CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`n" +
           "CREATE USER IF NOT EXISTS 'bf'@'localhost' IDENTIFIED BY '$dbPw'; ALTER USER 'bf'@'localhost' IDENTIFIED BY '$dbPw';`n" +
           "CREATE USER IF NOT EXISTS 'bf'@'127.0.0.1' IDENTIFIED BY '$dbPw'; ALTER USER 'bf'@'127.0.0.1' IDENTIFIED BY '$dbPw';`n" +
           "GRANT ALL ON brotherfitness.* TO 'bf'@'localhost'; GRANT ALL ON brotherfitness.* TO 'bf'@'127.0.0.1'; FLUSH PRIVILEGES;`n"
}
function NewSecret($n) { -join ((48..57) + (65..90) + (97..122) | Get-Random -Count $n | ForEach-Object { [char]$_ }) }

try {
    Write-Host 'Brother Fitness - instalação do sistema da recepção' -ForegroundColor Green
    New-Item -ItemType Directory -Force -Path $Base, "$Base\baixados" | Out-Null
    $dl = "$Base\baixados"

    Step 'Conferindo a conexão com a nuvem'
    $v = Invoke-RestMethod -Uri "$Url/api/sync.php?acao=versao" -Headers @{ Authorization = "Bearer $Token" } -UseBasicParsing
    Write-Host "    nuvem OK (versão $($v.version))"

    Step 'Componentes do Windows (Visual C++)'
    Download 'https://aka.ms/vs/17/release/vc_redist.x64.exe' "$dl\vc_redist.x64.exe"
    Start-Process "$dl\vc_redist.x64.exe" -ArgumentList '/install', '/quiet', '/norestart' -Wait

    if (-not (Test-Path "$Base\php\php.exe")) {
        Step "PHP $PhpVer"
        Download @("https://windows.php.net/downloads/releases/archives/php-$PhpVer-nts-Win32-vs16-x64.zip",
                   "https://windows.php.net/downloads/releases/php-$PhpVer-nts-Win32-vs16-x64.zip") "$dl\php.zip"
        Expand-Archive "$dl\php.zip" "$Base\php" -Force
    }
    Download 'https://curl.se/ca/cacert.pem' "$Base\cacert.pem"
    $ini = Get-Content "$Base\php\php.ini-production" -Raw
    foreach ($ext in 'curl', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo_mysql', 'zip', 'exif') {
        $ini = $ini -replace "(?m)^;extension=$ext\s*$", "extension=$ext"
    }
    $ini += "`r`n[brotherfitness]`r`nextension_dir=`"$Base\php\ext`"`r`ndate.timezone=America/Sao_Paulo`r`ncurl.cainfo=`"$Base\cacert.pem`"`r`nopenssl.cafile=`"$Base\cacert.pem`"`r`nupload_max_filesize=16M`r`npost_max_size=64M`r`nmemory_limit=512M`r`nmax_execution_time=120`r`n"
    WriteUtf8 "$Base\php\php.ini" $ini

    if (-not (Test-Path "$Base\mariadb\bin\mariadbd.exe")) {
        Step "Banco de dados MariaDB $MariaVer"
        Download "https://archive.mariadb.org/mariadb-$MariaVer/winx64-packages/mariadb-$MariaVer-winx64.zip" "$dl\mariadb.zip"
        Expand-Archive "$dl\mariadb.zip" "$dl\mariadb" -Force
        Move-Item "$dl\mariadb\mariadb-$MariaVer-winx64" "$Base\mariadb"
    }

    $cfgFile = "$Base\site\app\config.local.php"
    $fresh = -not (Test-Path "$Base\dados")
    if ($fresh) {
        Step 'Criando o banco da academia'
        $rootPw = NewSecret 24
        $dbPw = NewSecret 24
        & "$Base\mariadb\bin\mariadb-install-db.exe" "--datadir=$Base\dados" "--service=BrotherFitnessDB" "--password=$rootPw" "--port=$DbPort"
        Start-Service BrotherFitnessDB
        WaitDb
        WriteUtf8 "$Base\senha-banco-root.txt" "Senha do usuário root do MariaDB (porta $DbPort): $rootPw`r`nGuarde em lugar seguro.`r`n"
        if (-not (Sql 'root' $rootPw (UserSql $dbPw))) { Write-Host '    aviso: não criou o usuário do banco; vou consertar adiante.' -ForegroundColor Yellow }
    } else {
        Start-Service BrotherFitnessDB -ErrorAction SilentlyContinue
        WaitDb
    }

    Step 'Baixando o sistema da nuvem'
    Invoke-WebRequest -Uri "$Url/api/sync.php?acao=pacote" -Headers @{ Authorization = "Bearer $Token" } -OutFile "$dl\sistema.zip" -UseBasicParsing
    if (Test-Path $cfgFile) { Copy-Item $cfgFile "$dl\config.local.php.bak" -Force }
    Expand-Archive "$dl\sistema.zip" "$Base\site" -Force
    New-Item -ItemType Directory -Force -Path "$Base\site\app\logs" | Out-Null

    if ($fresh) {
        $cfg = "<?php`r`n// Gerado pelo instalador. Sistema LOCAL da recepção.`r`nreturn [`r`n" +
               "    'db' => ['dsn' => 'mysql:host=127.0.0.1;port=$DbPort;dbname=brotherfitness;charset=utf8mb4', 'user' => 'bf', 'pass' => '$dbPw'],`r`n" +
               "    'node' => 'local',`r`n    'sync' => ['url' => '$Url', 'token' => '$Token'],`r`n];`r`n"
        WriteUtf8 $cfgFile $cfg
    } elseif (Test-Path "$dl\config.local.php.bak") {
        Copy-Item "$dl\config.local.php.bak" $cfgFile -Force
    }

    Step 'Conferindo o acesso ao banco'
    $dbPw = ([regex]::Match((Get-Content $cfgFile -Raw), "'pass'\s*=>\s*'([^']*)'")).Groups[1].Value
    if (Sql 'bf' $dbPw 'SELECT 1;' ) {
        Write-Host '    banco OK'
    } else {
        Write-Host '    consertando o usuário do banco...' -ForegroundColor Yellow
        $rootPw = ([regex]::Match((Get-Content "$Base\senha-banco-root.txt" -Raw -ErrorAction SilentlyContinue), ':\s*(\S+)')).Groups[1].Value
        $ok = $rootPw -and (Sql 'root' $rootPw (UserSql $dbPw))
        if (-not $ok) {
            # Senha root desconhecida: reinicia o banco sem checar senhas, redefine root e o usuário do sistema
            $rootPw = NewSecret 24
            Stop-Service BrotherFitnessDB -Force
            $tmp = Start-Process "$Base\mariadb\bin\mariadbd.exe" -ArgumentList "--defaults-file=`"$Base\dados\my.ini`"", '--skip-grant-tables', '--console' -PassThru -WindowStyle Hidden
            WaitDb
            $ok = Sql 'root' '' ("FLUSH PRIVILEGES; ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootPw';`n" + (UserSql $dbPw))
            Stop-Process -Id $tmp.Id -Force; Start-Sleep -Seconds 3
            Start-Service BrotherFitnessDB; WaitDb
            WriteUtf8 "$Base\senha-banco-root.txt" "Senha do usuário root do MariaDB (porta $DbPort): $rootPw`r`nGuarde em lugar seguro.`r`n"
        }
        if (-not (Sql 'bf' $dbPw 'SELECT 1;')) { throw 'Não consegui acessar o banco de dados.' }
        Write-Host '    banco consertado'
    }

    Step 'Primeira sincronização (traz alunos, planos, pagamentos e usuários da nuvem)'
    w32tm /resync /force 2>$null | Out-Null
    & "$Base\php\php.exe" "$Base\site\app\worker.php" --once
    if ($LASTEXITCODE -ne 0) { Write-Host '    aviso: a primeira sincronização não terminou; ela continua sozinha depois.' -ForegroundColor Yellow }

    Step 'Serviços que iniciam com o Windows'
    $tarefas = @{ 'Painel' = "$Base\site\app\local\servidor.bat"; 'Sincronizacao' = "$Base\site\app\local\sincronizar.bat" }
    foreach ($nome in $tarefas.Keys) {
        Stop-ScheduledTask -TaskPath '\BrotherFitness\' -TaskName $nome -ErrorAction SilentlyContinue
    }
    Get-Process php -ErrorAction SilentlyContinue | Where-Object { $_.Path -like "$Base*" } | Stop-Process -Force
    # Funciona também na bateria (notebook), sem limite de tempo e reinicia se cair
    $cfgTarefa = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit ([TimeSpan]::Zero) `
                 -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) -StartWhenAvailable -MultipleInstances IgnoreNew
    $quem = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
    foreach ($nome in $tarefas.Keys) {
        $acao = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument "/c `"$($tarefas[$nome])`""
        Register-ScheduledTask -TaskPath '\BrotherFitness\' -TaskName $nome -Action $acao -Trigger (New-ScheduledTaskTrigger -AtStartup) `
            -Settings $cfgTarefa -Principal $quem -Force | Out-Null
        Start-ScheduledTask -TaskPath '\BrotherFitness\' -TaskName $nome
    }

    Step 'Liberando a porta do painel na rede interna'
    Get-NetFirewallRule -DisplayName 'Brother Fitness (painel)' -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    New-NetFirewallRule -DisplayName 'Brother Fitness (painel)' -Direction Inbound -LocalPort $WebPort -Protocol TCP -Action Allow -Profile Private, Domain | Out-Null

    Step 'Conferindo se o painel abriu'
    $ok = $false
    for ($i = 0; $i -lt 30 -and -not $ok; $i++) {
        try { Invoke-WebRequest -Uri "http://127.0.0.1:$WebPort/login.php" -UseBasicParsing -TimeoutSec 3 | Out-Null; $ok = $true } catch { Start-Sleep -Seconds 1 }
    }
    if (-not $ok) {
        Write-Host '    O painel não respondeu. Diagnóstico:' -ForegroundColor Yellow
        & "$Base\php\php.exe" -v
        if (Test-Path "$Base\site\app\logs\servidor.log") { Get-Content "$Base\site\app\logs\servidor.log" -Tail 15 }
        Get-ScheduledTask -TaskPath '\BrotherFitness\' | Get-ScheduledTaskInfo | Format-Table TaskName, LastRunTime, LastTaskResult -AutoSize
        throw 'O painel local não iniciou.'
    }
    Write-Host '    painel OK'

    Step 'Atalho na área de trabalho'
    # Abre o sistema numa janela própria (sem barra do navegador), com a logo da academia
    $edge = @("${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe", "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
    $icone = "$Base\site\assets\img\app.ico"
    $sh = New-Object -ComObject WScript.Shell
    $menu = "$env:ProgramData\Microsoft\Windows\Start Menu\Programs"
    foreach ($pasta in @([Environment]::GetFolderPath('CommonDesktopDirectory'), $menu)) {
        if (-not $pasta) { continue }
        $a = $sh.CreateShortcut("$pasta\Brother Fitness.lnk")
        if ($edge) { $a.TargetPath = $edge; $a.Arguments = "--app=http://localhost:$WebPort/login.php" }
        else { $a.TargetPath = "http://localhost:$WebPort/login.php" }
        $a.IconLocation = "$icone,0"
        $a.Description = 'Sistema da recepção Brother Fitness'
        $a.Save()
    }
    # Remove atalhos antigos (.url sem ícone)
    foreach ($pasta in @([Environment]::GetFolderPath('Desktop'), [Environment]::GetFolderPath('CommonDesktopDirectory'))) {
        Remove-Item "$pasta\Brother Fitness - Recepcao.url" -Force -ErrorAction SilentlyContinue
    }
    Write-Host '    atalho "Brother Fitness" criado'

    Write-Host ''
    Write-Host 'Pronto! O sistema da recepção está instalado.' -ForegroundColor Green
    Write-Host "Abra pelo atalho 'Brother Fitness' na área de trabalho ou em http://localhost:$WebPort"
    Write-Host 'Entre com o mesmo e-mail e senha do site. Configure o leitor facial no menu Catraca.'
    Start-Sleep -Seconds 3
    Start-Process "$([Environment]::GetFolderPath('CommonDesktopDirectory'))\Brother Fitness.lnk"
} catch {
    Write-Host ''
    Write-Host "ERRO: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host 'Tire um print desta tela e envie para o suporte.'
}
Read-Host 'Pressione Enter para fechar'
