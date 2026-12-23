<#
.SYNOPSIS
    Panel local para ver las ramas activas y unirlas a main con un clic.

.DESCRIPTION
    Abre http://127.0.0.1:8095 en el navegador y lista las ramas que tienen commits
    que main todavía no tiene. Cada rama tiene dos botones: unir solo en esta
    computadora, o unir y subir a GitHub (pide confirmación en el navegador).
    El trabajo lo hace herramientas/publicar_rama.ps1.

    Solo escucha en 127.0.0.1. Para cerrarlo, presiona Ctrl+C en esta ventana.

.PARAMETER Puerto
    Puerto local. 8095 si no se dice.

.PARAMETER SinAbrirNavegador
    No abre el navegador automáticamente.

.EXAMPLE
    .\herramientas\panel_ramas.ps1
#>
param(
    [int]$Puerto = 8095,
    [switch]$SinAbrirNavegador
)

$ErrorActionPreference = 'Stop'
# git escribe en UTF-8; sin esto PowerShell 5.1 lo lee con la página de códigos
# de la consola y los acentos y las comillas «» salen rotos en el panel.
try { [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false) } catch {}
$repo = Split-Path -Parent $PSScriptRoot
$publicar = Join-Path $PSScriptRoot 'publicar_rama.ps1'
$prefijo = "http://127.0.0.1:$Puerto/"
$origenPermitido = "http://127.0.0.1:$Puerto"

$html = @'
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Ramas de WebParroquia</title>
<style>
body { font-family: system-ui, "Segoe UI", sans-serif; margin: 2rem; color: #222; max-width: 1000px; }
h1 { font-size: 1.3rem; }
table { border-collapse: collapse; width: 100%; }
th, td { border-bottom: 1px solid #ddd; padding: .5rem; text-align: left; vertical-align: top; }
th { background: #f5f5f5; }
button { padding: .35rem .7rem; margin: 0 .3rem .3rem 0; cursor: pointer; }
button:disabled { opacity: .5; cursor: default; }
.tag { font-size: .8rem; color: #555; }
.aviso { color: #8a5a00; min-height: 1.2rem; }
#salida { white-space: pre-wrap; background: #111; color: #eee; padding: 1rem; border-radius: 6px; margin-top: 1rem; display: none; font-size: .85rem; }
</style>
</head>
<body>
<h1>Ramas con cambios que main no tiene</h1>
<p>Rama actual: <strong id="actual">...</strong></p>
<p class="aviso" id="aviso"></p>
<div id="subir" hidden style="background:#fff8e6;border:1px solid #e8c770;border-radius:6px;padding:.8rem 1rem;margin-bottom:1rem;">
  <p style="margin:0 0 .4rem 0;"><strong id="subirTexto"></strong></p>
  <pre id="subirLista" style="margin:0 0 .6rem 0;font-size:.85rem;white-space:pre-wrap;"></pre>
  <button id="subirBoton">Subir main a GitHub</button>
</div>
<p id="estado">Cargando ramas...</p>
<table id="tabla" hidden>
  <thead><tr><th>Rama</th><th>Commits</th><th>Último cambio</th><th>Dónde está</th><th>Acciones</th></tr></thead>
  <tbody></tbody>
</table>
<pre id="salida"></pre>
<script>
const estado = document.getElementById('estado');
const tabla = document.getElementById('tabla');
const cuerpo = tabla.querySelector('tbody');
const aviso = document.getElementById('aviso');
const salida = document.getElementById('salida');

function celda(texto) {
  const td = document.createElement('td');
  td.textContent = texto;
  return td;
}

function boton(texto, alHacerClic, desactivado) {
  const b = document.createElement('button');
  b.textContent = texto;
  b.disabled = desactivado;
  b.addEventListener('click', alHacerClic);
  return b;
}

async function cargar() {
  estado.textContent = 'Cargando ramas...';
  try {
    const r = await fetch('/api/ramas');
    const d = await r.json();
    document.getElementById('actual').textContent = d.actual || '(ninguna)';
    aviso.textContent = d.limpio ? '' : 'Hay cambios sin confirmar en el proyecto. Guárdalos o haz commit antes de unir una rama.';
    cuerpo.textContent = '';
    const caja = document.getElementById('subir');
    if (d.mainSinSubir.length > 0) {
      caja.hidden = false;
      document.getElementById('subirTexto').textContent = 'main tiene ' + d.mainSinSubir.length + ' commit(s) que GitHub todavía no tiene:';
      document.getElementById('subirLista').textContent = d.mainSinSubir.join('\n');
      const b = document.getElementById('subirBoton');
      b.disabled = false;
      b.onclick = subirMain;
    } else {
      caja.hidden = true;
    }
    if (d.ramas.length === 0) {
      estado.textContent = 'No hay ramas con cambios pendientes de unir a main.';
      tabla.hidden = true;
      return;
    }
    estado.textContent = d.ramas.length + ' rama(s) con cambios que main no tiene:';
    tabla.hidden = false;
    for (const rama of d.ramas) {
      const tr = document.createElement('tr');
      const tdNombre = document.createElement('td');
      const nombre = document.createElement('strong');
      nombre.textContent = rama.nombre;
      const asunto = document.createElement('div');
      asunto.className = 'tag';
      asunto.textContent = rama.asunto;
      tdNombre.appendChild(nombre);
      tdNombre.appendChild(asunto);
      tr.appendChild(tdNombre);
      tr.appendChild(celda(rama.adelante));
      tr.appendChild(celda(rama.fecha));
      let donde = 'Solo en GitHub';
      if (rama.local) donde = rama.remoto ? 'Aquí y en GitHub' : 'Solo aquí';
      tr.appendChild(celda(donde));
      const tdAcc = document.createElement('td');
      tdAcc.appendChild(boton('Unir solo aquí', () => ejecutar(rama.nombre, false), !d.limpio));
      tdAcc.appendChild(boton('Unir y subir a GitHub', () => ejecutar(rama.nombre, true), !d.limpio));
      tr.appendChild(tdAcc);
      cuerpo.appendChild(tr);
    }
  } catch (e) {
    estado.textContent = 'No se pudo leer el estado: ' + e.message;
  }
}

async function ejecutar(nombre, subir) {
  const pregunta = subir
    ? '¿Unir "' + nombre + '" a main y SUBIRLO a GitHub? Queda publicado.'
    : '¿Unir "' + nombre + '" a main solo en esta computadora (sin subir)?';
  if (!confirm(pregunta)) return;
  document.querySelectorAll('button').forEach(b => b.disabled = true);
  salida.style.display = 'block';
  salida.textContent = 'Uniendo ' + nombre + '...';
  try {
    const r = await fetch('/api/unir', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ rama: nombre, subir: subir })
    });
    const d = await r.json();
    salida.textContent = (d.ok ? 'Listo.\n\n' : 'No se completó.\n\n') + d.texto;
  } catch (e) {
    salida.textContent = 'Error: ' + e.message;
  }
  await cargar();
}

async function subirMain() {
  if (!confirm('¿Subir main a GitHub? Queda publicado en el repositorio.')) return;
  document.querySelectorAll('button').forEach(b => b.disabled = true);
  salida.style.display = 'block';
  salida.textContent = 'Subiendo main...';
  try {
    const r = await fetch('/api/subir-main', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: '{}'
    });
    const d = await r.json();
    salida.textContent = (d.ok ? 'Listo.\n\n' : 'No se completó.\n\n') + d.texto;
  } catch (e) {
    salida.textContent = 'Error: ' + e.message;
  }
  await cargar();
}

cargar();
</script>
</body>
</html>
'@

function Enviar {
    param($Respuesta, [int]$Codigo, [string]$Tipo, [string]$Texto)
    $bytes = [System.Text.Encoding]::UTF8.GetBytes($Texto)
    $Respuesta.StatusCode = $Codigo
    $Respuesta.ContentType = $Tipo
    $Respuesta.ContentLength64 = $bytes.Length
    $Respuesta.OutputStream.Write($bytes, 0, $bytes.Length)
    $Respuesta.OutputStream.Close()
}

function Get-Ramas {
    # Sin mantenimiento automático: si git no puede borrar un pack pregunta (y/n)
    # en la ventana y el panel se queda sin mostrar las ramas.
    & git -c maintenance.auto=false -c gc.auto=0 fetch --quiet origin
    $actual = (& git branch --show-current)
    $limpio = @(& git status --porcelain).Count -eq 0
    $lineas = @(& git for-each-ref --format='%(refname)|%(committerdate:short)|%(subject)' refs/heads refs/remotes/origin)

    $mapa = @{}
    foreach ($linea in $lineas) {
        $partes = $linea -split '\|', 3
        $ref = $partes[0]
        if ($ref -like 'refs/heads/*') { $nombre = $ref.Substring(11); $esLocal = $true }
        elseif ($ref -like 'refs/remotes/origin/*') { $nombre = $ref.Substring(20); $esLocal = $false }
        else { continue }
        if ($nombre -eq 'main' -or $nombre -eq 'HEAD') { continue }
        if (-not $mapa.ContainsKey($nombre)) {
            $mapa[$nombre] = @{ esLocal = $false; esRemoto = $false; fecha = $partes[1]; asunto = $partes[2] }
        }
        if ($esLocal) {
            $mapa[$nombre].esLocal = $true
            $mapa[$nombre].fecha = $partes[1]
            $mapa[$nombre].asunto = $partes[2]
        }
        else {
            $mapa[$nombre].esRemoto = $true
        }
    }

    $ramas = @()
    foreach ($nombre in $mapa.Keys) {
        $info = $mapa[$nombre]
        $ref = if ($info.esLocal) { $nombre } else { "origin/$nombre" }
        $conteo = @((& git rev-list --left-right --count "main...$ref") -split '\s+' | Where-Object { $_ -ne '' })
        $adelante = [int]$conteo[1]
        if ($adelante -eq 0) { continue }
        $ramas += [pscustomobject]@{
            nombre   = $nombre
            adelante = $adelante
            fecha    = $info.fecha
            asunto   = $info.asunto
            local    = [bool]$info.esLocal
            remoto   = [bool]$info.esRemoto
        }
    }
    $ordenadas = @($ramas | Sort-Object -Property fecha -Descending)
    # Commits que main tiene y GitHub no (por ejemplo, después de unir una rama en local).
    $sinSubir = @(& git log --format='%h %s' 'origin/main..main')
    return [pscustomobject]@{ actual = $actual; limpio = $limpio; ramas = $ordenadas; mainSinSubir = $sinSubir }
}

function Invoke-SubirMain {
    # cmd junta stdout y stderr de git en texto plano; así PowerShell no los trata como errores.
    $salida = cmd.exe /c 'git push origin main 2>&1' | Out-String
    $ok = ($LASTEXITCODE -eq 0)
    if ($ok) { $salida += "`nmain subido a GitHub.`nSiguiente paso en el hosting: cPanel → Git™ Version Control → Update from Remote → Deploy HEAD Commit." }
    return [pscustomobject]@{ ok = $ok; texto = $salida }
}

function Invoke-Unir {
    param([string]$Rama, [bool]$Subir)
    if ($Rama -notmatch '^[A-Za-z0-9._/-]+$' -or $Rama -eq 'main' -or $Rama -match '\.\.') {
        return [pscustomobject]@{ ok = $false; texto = 'Nombre de rama no válido.' }
    }
    & git show-ref --verify --quiet "refs/heads/$Rama"
    if ($LASTEXITCODE -ne 0) {
        & git show-ref --verify --quiet "refs/remotes/origin/$Rama"
        if ($LASTEXITCODE -ne 0) {
            return [pscustomobject]@{ ok = $false; texto = "No existe la rama '$Rama'." }
        }
        & git branch --track $Rama "origin/$Rama" | Out-Null
    }
    # Se ejecuta en otro proceso: así el stderr de git no se convierte en error de PowerShell.
    # La salida del proceso hijo se fuerza a UTF-8 para que git y PowerShell se lean bien.
    $comando = 'try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch {}; & ''' + $publicar.Replace("'", "''") + ''' -Rama ' + $Rama + ' -Si'
    if (-not $Subir) { $comando += ' -SinPush' }
    $argumentos = '-NoProfile -ExecutionPolicy Bypass -Command "' + $comando + '"'
    $archivoSalida = [System.IO.Path]::GetTempFileName()
    $archivoError = [System.IO.Path]::GetTempFileName()
    try {
        $proceso = Start-Process -FilePath 'powershell.exe' -ArgumentList $argumentos -WorkingDirectory $repo `
            -NoNewWindow -Wait -PassThru -RedirectStandardOutput $archivoSalida -RedirectStandardError $archivoError
        $utf8 = New-Object System.Text.UTF8Encoding($false)
        $texto = [System.IO.File]::ReadAllText($archivoSalida, $utf8) + [System.IO.File]::ReadAllText($archivoError, $utf8)
        $ok = ($proceso.ExitCode -eq 0)
    }
    finally {
        Remove-Item -Force -ErrorAction SilentlyContinue $archivoSalida, $archivoError
    }
    return [pscustomobject]@{ ok = $ok; texto = $texto }
}

$listener = New-Object System.Net.HttpListener
$listener.Prefixes.Add($prefijo)
try {
    $listener.Start()
}
catch {
    Write-Host "No se pudo abrir $prefijo. ¿Ya está corriendo el panel?" -ForegroundColor Red
    exit 1
}

Set-Location $repo
Write-Host "Panel de ramas en $prefijo  (Ctrl+C para cerrarlo)" -ForegroundColor Cyan
if (-not $SinAbrirNavegador) { Start-Process $prefijo }

try {
    while ($listener.IsListening) {
        $contexto = $listener.GetContext()
        $req = $contexto.Request
        $res = $contexto.Response
        try {
            $ruta = $req.Url.AbsolutePath
            if ($req.HttpMethod -eq 'GET' -and $ruta -eq '/') {
                Enviar $res 200 'text/html; charset=utf-8' $html
            }
            elseif ($req.HttpMethod -eq 'GET' -and $ruta -eq '/api/ramas') {
                $datos = Get-Ramas
                Enviar $res 200 'application/json; charset=utf-8' (ConvertTo-Json -InputObject $datos -Depth 4)
            }
            elseif ($req.HttpMethod -eq 'POST' -and $ruta -eq '/api/unir') {
                if ($req.Headers['Origin'] -ne $origenPermitido) {
                    Enviar $res 403 'application/json; charset=utf-8' '{"ok":false,"texto":"Origen no permitido."}'
                }
                else {
                    $lector = New-Object System.IO.StreamReader($req.InputStream, [System.Text.Encoding]::UTF8)
                    $pedido = $lector.ReadToEnd() | ConvertFrom-Json
                    $resultado = Invoke-Unir -Rama ([string]$pedido.rama) -Subir ([bool]$pedido.subir)
                    Enviar $res 200 'application/json; charset=utf-8' (ConvertTo-Json -InputObject $resultado)
                }
            }
            elseif ($req.HttpMethod -eq 'POST' -and $ruta -eq '/api/subir-main') {
                if ($req.Headers['Origin'] -ne $origenPermitido) {
                    Enviar $res 403 'application/json; charset=utf-8' '{"ok":false,"texto":"Origen no permitido."}'
                }
                else {
                    $resultado = Invoke-SubirMain
                    Enviar $res 200 'application/json; charset=utf-8' (ConvertTo-Json -InputObject $resultado)
                }
            }
            else {
                Enviar $res 404 'text/plain; charset=utf-8' 'No encontrado.'
            }
        }
        catch {
            $error_ = [pscustomobject]@{ ok = $false; texto = $_.Exception.Message }
            Enviar $res 500 'application/json; charset=utf-8' (ConvertTo-Json -InputObject $error_)
        }
    }
}
finally {
    $listener.Stop()
}
