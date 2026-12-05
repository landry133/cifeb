<#
  Met en ligne le site CIFEB en une commande.

    .\deploy.ps1 "Description de la modification"

  1. Code + images : commit puis git push. GitHub Actions envoie thèmes, plugins
     et médiathèque sur cifeb.net (voir .github/workflows/deploy.yml).
  2. Réglages WordPress : exportés du site local puis importés en ligne par SSH
     (jamais via GitHub, car ils contiennent des clés et mots de passe de plugins).

  Options :
    -Simulation      montre les réglages qui changeraient, sans rien modifier
    -SansReglages    ne pousse que le code et les images
    -ReglagesSeuls   ne pousse que les réglages
#>
param(
    [string]$Message = "Mise à jour du site",
    [switch]$Simulation,
    [switch]$SansReglages,
    [switch]$ReglagesSeuls
)

$ErrorActionPreference = 'Stop'
$Root      = $PSScriptRoot
$Php       = 'D:\wamp64\bin\php\php8.2.18\php.exe'
$Key       = Join-Path $HOME '.ssh\cifeb_deploy'
$Remote    = 'cifeb1704387@cifeb.net'
$RemoteDir = '/home/cifeb-deploy'
$SitePath  = '/htdocs'

function Invoke-Native([string]$Exe, [string[]]$Arguments) {
    & $Exe @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Échec : $Exe $($Arguments -join ' ')" }
}

# ---------- 1. Code et images ----------
if (-not $ReglagesSeuls -and -not $Simulation) {
    Write-Host "`n== Code et images ==" -ForegroundColor Cyan
    Push-Location $Root
    try {
        Invoke-Native git @('add', '-A')
        git diff --cached --quiet
        if ($LASTEXITCODE -ne 0) {
            Invoke-Native git @('commit', '-m', $Message)
        } else {
            Write-Host "Aucun changement de code ou d'image à committer."
        }
        Invoke-Native git @('push', 'origin', 'main')
        Write-Host "Poussé sur GitHub : le déploiement démarre dans l'onglet Actions." -ForegroundColor Green
    } finally { Pop-Location }
}

# ---------- 2. Réglages WordPress ----------
if (-not $SansReglages) {
    Write-Host "`n== Réglages WordPress ==" -ForegroundColor Cyan
    $Export = Join-Path $env:TEMP ("cifeb-reglages-{0}.json" -f [guid]::NewGuid())
    try {
        Invoke-Native $Php @((Join-Path $Root 'deploy\export-settings.php'), (Join-Path $Root 'wp-load.php'), $Export)

        $ssh = @('-i', $Key, '-o', 'BatchMode=yes', '-p', '22')
        Invoke-Native ssh ($ssh + @($Remote, "mkdir -p $RemoteDir/sauvegardes && chmod 700 $RemoteDir"))
        Invoke-Native scp @('-q', '-i', $Key, '-o', 'BatchMode=yes', '-P', '22',
            (Join-Path $Root 'deploy\settings-rules.php'),
            (Join-Path $Root 'deploy\import-settings.php'),
            $Export, "${Remote}:$RemoteDir/")

        $name  = Split-Path $Export -Leaf
        $apply = if ($Simulation) { '' } else { '--apply' }
        $cmd   = "cd $RemoteDir && php import-settings.php $SitePath/wp-load.php $name $apply --backup-dir=$RemoteDir/sauvegardes; status=`$?; rm -f $name; exit `$status"
        Invoke-Native ssh ($ssh + @($Remote, $cmd))
    } finally {
        Remove-Item $Export -ErrorAction SilentlyContinue
    }
}

Write-Host "`nTerminé." -ForegroundColor Green
