<#
.SYNOPSIS
    Une una rama a main y sube main a GitHub, con revisiones antes de tocar nada.

.DESCRIPTION
    Pasos:
      1. Verifica que el árbol de trabajo esté limpio y que la rama exista.
      2. Cambia a main y lo pone al día con el remoto (solo avance rápido).
      3. Muestra los commits que se van a unir y pide confirmación.
      4. Hace un merge sin avance rápido (--no-ff), para que la rama quede visible en el historial.
      5. Muestra los archivos cambiados y pide confirmación para subir main.

    Si algo falla, se detiene y no fuerza nada. No borra la rama.

    Importante: subir main a GitHub no actualiza el sitio por sí solo. En cPanel hay que
    usar Git™ Version Control → Update from Remote → Deploy HEAD Commit, salvo que
    tu cPanel tenga un webhook de GitHub configurado.

.PARAMETER Rama
    Nombre de la rama que se une a main.

.PARAMETER Remoto
    Nombre del remoto. origin si no se dice.

.PARAMETER SinPush
    Hace el merge local pero no sube nada.

.PARAMETER Si
    No pide confirmaciones. Úsalo solo cuando ya revisaste la rama.

.EXAMPLE
    .\herramientas\publicar_rama.ps1 -Rama calendario-mes-dic-ene

.EXAMPLE
    .\herramientas\publicar_rama.ps1 -Rama preparar-cpanel -SinPush
#>
param(
    [Parameter(Mandatory = $true)][string]$Rama,
    [string]$Remoto = 'origin',
    [switch]$SinPush,
    [switch]$Si
)

$ErrorActionPreference = 'Stop'

function Invoke-Git {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]]$GitArgs)
    & git -c maintenance.auto=false -c gc.auto=0 @GitArgs
    if ($LASTEXITCODE -ne 0) {
        throw "git $($GitArgs -join ' ') falló (código $LASTEXITCODE)."
    }
}

function Confirmar([string]$pregunta) {
    if ($Si) { return $true }
    $respuesta = Read-Host "$pregunta (s/n)"
    return $respuesta -match '^(s|si|sí|y|yes)$'
}

try {
    # 1. Verificaciones
    $sucio = & git status --porcelain
    if ($sucio) {
        Write-Host 'Hay cambios sin confirmar. Haz commit o guarda los cambios antes de continuar:' -ForegroundColor Red
        $sucio | ForEach-Object { Write-Host "  $_" }
        exit 1
    }
    & git rev-parse --verify --quiet "refs/heads/$Rama" | Out-Null
    if ($LASTEXITCODE -ne 0) {
        Write-Host "No existe la rama local '$Rama'." -ForegroundColor Red
        exit 1
    }

    # 2. main al día
    Write-Host "→ Actualizando main desde $Remoto..." -ForegroundColor Cyan
    Invoke-Git fetch $Remoto
    Invoke-Git switch main
    Invoke-Git pull --ff-only $Remoto main

    # 3. Qué se va a unir
    $pendientes = @(& git log --oneline "main..$Rama")
    if ($pendientes.Count -eq 0) {
        Write-Host "La rama '$Rama' no trae commits nuevos para main. Nada que hacer." -ForegroundColor Yellow
        exit 0
    }
    Write-Host ''
    Write-Host "Commits de '$Rama' que entrarán a main:" -ForegroundColor Cyan
    $pendientes | ForEach-Object { Write-Host "  $_" }
    Write-Host ''
    if (-not (Confirmar "¿Unir '$Rama' a main")) {
        Invoke-Git switch $Rama
        Write-Host 'Cancelado. Te dejé de nuevo en la rama.' -ForegroundColor Yellow
        exit 0
    }

    # 4. Merge
    Invoke-Git merge --no-ff $Rama -m "Merge $Rama en main"

    Write-Host ''
    Write-Host 'Archivos que cambian respecto a lo que había en main:' -ForegroundColor Cyan
    Invoke-Git diff --stat "$Remoto/main" HEAD

    # 5. Subir
    if ($SinPush) {
        Write-Host ''
        Write-Host 'Listo: merge local hecho. No se subió nada (-SinPush).' -ForegroundColor Green
        exit 0
    }
    Write-Host ''
    if (-not (Confirmar "¿Subir main a $Remoto (esto queda en GitHub)")) {
        Write-Host "No se subió nada. El merge quedó local; puedes subirlo después con: git push $Remoto main" -ForegroundColor Yellow
        exit 0
    }
    Invoke-Git push $Remoto main

    Write-Host ''
    Write-Host 'main subido a GitHub.' -ForegroundColor Green
    Write-Host 'Siguiente paso en el hosting: cPanel → Git™ Version Control → Update from Remote → Deploy HEAD Commit.' -ForegroundColor Cyan
}
catch {
    Write-Host ''
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host 'Se detuvo el proceso. No se forzó nada. Revisa el mensaje y vuelve a intentar.' -ForegroundColor Red
    exit 1
}
