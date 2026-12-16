<?php
/**
 * Standalone backend activity monitor.
 *
 * Serves the monitor UI and its JSON polling endpoint so API request status and
 * latency remain visible at the backend origin without adding them to the React admin.
 */

require_once __DIR__ . '/../vendor/autoload.php';

if (($_GET['monitor'] ?? '') === 'eventos') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $limite = filter_var($_GET['limite'] ?? 100, FILTER_VALIDATE_INT);
        $eventos = \LuxorCollection\Services\ApiEventLogger::ultimos(max(1, min(250, $limite ?: 100)));
        $eventos = array_map(static function (array $evento): array {
            return [
                'timestamp' => (string)($evento['timestamp'] ?? ''),
                'action' => (string)($evento['action'] ?? ''),
                'category' => (string)($evento['category'] ?? ''),
                'method' => (string)($evento['method'] ?? ''),
                'status' => (int)($evento['status'] ?? 0),
                'duration_ms' => (float)($evento['duration_ms'] ?? 0),
            ];
        }, $eventos);
        echo json_encode(['ok' => true, 'data' => $eventos], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $error) {
        error_log('[Backend monitor] No se pudieron leer los eventos: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'No se pudieron cargar los eventos del backend.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitor del backend | Luxor Collection</title>
    <style>
        :root { color-scheme: dark; --bg: #0b1020; --panel: #121a2d; --line: #26314a; --text: #f5f7ff; --muted: #9eabc7; --gold: #d4af37; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: radial-gradient(circle at 15% 0, #26304b 0, var(--bg) 42%); color: var(--text); font: 15px "Segoe UI", Tahoma, sans-serif; }
        main { width: min(1200px, calc(100% - 32px)); margin: 0 auto; padding: 36px 0; }
        header, .toolbar, .stats { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        header { margin-bottom: 24px; }
        h1 { margin: 0; font-size: clamp(1.7rem, 4vw, 2.5rem); }
        .subtitle, .muted { color: var(--muted); }
        .subtitle { margin: 8px 0 0; }
        button, select { border: 1px solid var(--line); border-radius: 10px; padding: 10px 14px; background: #1b2740; color: var(--text); font: inherit; }
        button { cursor: pointer; }
        button:hover { border-color: var(--gold); }
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); margin: 20px 0; }
        .card { padding: 18px; border: 1px solid var(--line); border-radius: 16px; background: rgba(18, 26, 45, .92); }
        .label { display: block; color: var(--muted); font-size: .78rem; text-transform: uppercase; letter-spacing: .08em; }
        .value { display: block; margin-top: 8px; font-size: 1.65rem; font-weight: 700; }
        .toolbar { justify-content: flex-start; flex-wrap: wrap; margin: 20px 0 12px; }
        .toolbar .muted { margin-left: auto; font-size: .85rem; }
        .table-wrap { overflow-x: auto; border: 1px solid var(--line); border-radius: 16px; background: rgba(18, 26, 45, .92); }
        table { width: 100%; border-collapse: collapse; min-width: 760px; }
        th, td { padding: 13px 15px; border-bottom: 1px solid var(--line); text-align: left; }
        th { color: var(--muted); font-size: .75rem; text-transform: uppercase; letter-spacing: .07em; }
        tr:last-child td { border-bottom: 0; }
        .status { display: inline-block; min-width: 48px; padding: 4px 8px; border-radius: 99px; text-align: center; font-weight: 700; font-size: .78rem; }
        .ok { color: #a7f3d0; background: #064e3b; }
        .warn { color: #fde68a; background: #713f12; }
        .fail { color: #fecaca; background: #7f1d1d; }
        .empty { padding: 30px; text-align: center; color: var(--muted); }
        .connection { display: inline-flex; align-items: center; gap: 8px; color: #a7f3d0; }
        .dot { width: 9px; height: 9px; border-radius: 50%; background: #34d399; box-shadow: 0 0 10px #34d399; }
        @media (max-width: 650px) { main { width: min(100% - 20px, 1200px); padding-top: 22px; } header { align-items: flex-start; flex-direction: column; } .stats { grid-template-columns: 1fr; gap: 10px; } .toolbar .muted { width: 100%; margin-left: 0; } }
    </style>
</head>
<body>
<main>
    <header>
        <div>
            <p class="label" style="color: var(--gold)">Luxor Collection · Backend</p>
            <h1>Monitor de actividad del API</h1>
            <p class="subtitle">Solicitudes, categorías, códigos HTTP y tiempos de respuesta. Se actualiza automáticamente cada 3 segundos.</p>
        </div>
        <div class="connection" id="connection"><span class="dot"></span><span>Conectando...</span></div>
    </header>

    <section class="stats" aria-label="Resumen de solicitudes">
        <div class="card"><span class="label">Solicitudes recibidas</span><strong class="value" id="total">—</strong></div>
        <div class="card"><span class="label">Respuestas exitosas</span><strong class="value" id="successful">—</strong></div>
        <div class="card"><span class="label">Errores HTTP</span><strong class="value" id="errors">—</strong></div>
    </section>

    <div class="toolbar">
        <label for="category" class="label">Filtrar por categoría</label>
        <select id="category"><option value="">Todas las categorías</option></select>
        <label for="status" class="label">Estado</label>
        <select id="status">
            <option value="">Todos</option>
            <option value="success">Éxitos (2xx)</option>
            <option value="error">Errores (4xx/5xx)</option>
        </select>
        <button id="refresh" type="button">Actualizar ahora</button>
        <span class="muted" id="updated">Esperando datos...</span>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Hora</th><th>Categoría</th><th>Acción / ruta</th><th>Método</th><th>HTTP</th><th>Duración</th></tr>
            </thead>
            <tbody id="events"></tbody>
        </table>
        <div class="empty" id="empty" hidden>No hay eventos para mostrar.</div>
    </div>
</main>
<script>
    const eventsNode = document.getElementById("events")
    const categoryNode = document.getElementById("category")
    const statusNode = document.getElementById("status")
    const emptyNode = document.getElementById("empty")
    let events = []

    /** Applies the selected category/status filters and rebuilds the visible event rows. */
    function render() {
        const category = categoryNode.value
        const status = statusNode.value
        const shown = events.filter((event) => {
            if (category && event.category !== category) return false
            if (status === "success" && (event.status < 200 || event.status >= 300)) return false
            if (status === "error" && event.status < 400) return false
            return true
        })

        eventsNode.replaceChildren()
        emptyNode.hidden = shown.length > 0
        shown.forEach((event) => {
            const row = document.createElement("tr")
            const values = [
                new Date(event.timestamp).toLocaleTimeString("es-CO"),
                event.category || "general",
                event.action,
                event.method,
                String(event.status),
                `${Number(event.duration_ms).toFixed(1)} ms`,
            ]
            values.forEach((value, index) => {
                const cell = document.createElement("td")
                cell.textContent = value
                if (index === 4) {
                    const badge = document.createElement("span")
                    badge.className = `status ${event.status >= 500 ? "fail" : event.status >= 400 ? "warn" : "ok"}`
                    badge.textContent = value
                    cell.replaceChildren(badge)
                }
                row.appendChild(cell)
            })
            eventsNode.appendChild(row)
        })
    }

    /** Fetches the latest backend events, updates counters, and reports connectivity. */
    async function loadEvents() {
        const connectionNode = document.getElementById("connection")
        try {
            const response = await fetch("?monitor=eventos&limite=250", { cache: "no-store" })
            const result = await response.json()
            if (!response.ok || !result.ok) throw new Error(result.error || `HTTP ${response.status}`)
            events = result.data
            const previousCategory = categoryNode.value
            const categories = [...new Set(events.map((event) => event.category).filter(Boolean))].sort()
            categoryNode.replaceChildren(new Option("Todas las categorías", ""))
            categories.forEach((category) => categoryNode.add(new Option(category, category)))
            categoryNode.value = categories.includes(previousCategory) ? previousCategory : ""
            document.getElementById("total").textContent = events.length
            document.getElementById("successful").textContent = events.filter((event) => event.status >= 200 && event.status < 300).length
            document.getElementById("errors").textContent = events.filter((event) => event.status >= 400).length
            document.getElementById("updated").textContent = `Actualizado ${new Date().toLocaleTimeString("es-CO")}`
            connectionNode.lastElementChild.textContent = "Conectado"
            connectionNode.style.color = "#a7f3d0"
            render()
        } catch (error) {
            connectionNode.lastElementChild.textContent = `Sin conexión: ${error.message}`
            connectionNode.style.color = "#fecaca"
        }
    }

    categoryNode.addEventListener("change", render)
    statusNode.addEventListener("change", render)
    document.getElementById("refresh").addEventListener("click", loadEvents)
    loadEvents()
    window.setInterval(loadEvents, 3000)
</script>
</body>
</html>
