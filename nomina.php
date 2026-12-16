<?php
require_once "conexion.php";
$mensaje = "";

if (isset($_GET["sim"]) && $_GET["sim"] === "ok") {
    $mensaje = "Simulación completada: se generaron movimientos de empleado, asistencia y nómina para " . ($_GET["emp"] ?? "un empleado") . ".";
} elseif (isset($_GET["sim"]) && $_GET["sim"] === "error") {
    $mensaje = "Error en simulación: " . ($_GET["msg"] ?? "no se pudo completar");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["calcular_nomina"])) {
        $idPeriodo = (int)$_POST["id_periodo"];
        $periodo = $conexion->query("SELECT * FROM periodos_nomina WHERE id_periodo = $idPeriodo")->fetch_assoc();

        if ($periodo) {
            $empleados = $conexion->query("SELECT * FROM empleados WHERE estatus = 'activo'");
            $diasBase = $periodo["tipo_periodo"] === "semanal" ? 7 : ($periodo["tipo_periodo"] === "mensual" ? 30 : 15);
            $fIni = $conexion->real_escape_string($periodo["fecha_inicio"]);
            $fFin = $conexion->real_escape_string($periodo["fecha_fin"]);

            while ($emp = $empleados->fetch_assoc()) {
                $idEmp = (int)$emp["id_empleado"];
                $faltas = (int)($conexion->query("
                    SELECT COUNT(*) AS total FROM asistencias
                    WHERE id_empleado = $idEmp AND fecha BETWEEN '$fIni' AND '$fFin' AND estatus = 'falta'
                ")->fetch_assoc()["total"] ?? 0);

                $extras = (float)($conexion->query("
                    SELECT IFNULL(SUM(horas_extra), 0) AS total FROM asistencias
                    WHERE id_empleado = $idEmp AND fecha BETWEEN '$fIni' AND '$fFin'
                ")->fetch_assoc()["total"] ?? 0);

                $diasTrab = max(0, $diasBase - $faltas);
                $sueldo = round($diasTrab * (float)$emp["salario_diario"], 2);
                $pagoExtra = round($extras * ((float)$emp["salario_diario"] / 8) * 2, 2);
                $percepciones = round($sueldo + $pagoExtra, 2);
                $deducciones = round($percepciones * 0.14, 2);
                $neto = round($percepciones - $deducciones, 2);

                $conexion->query("
                    INSERT INTO nominas (id_periodo, id_empleado, dias_trabajados, total_percepciones, total_deducciones, total_neto, estatus)
                    VALUES ($idPeriodo, $idEmp, $diasTrab, $percepciones, $deducciones, $neto, 'aprobada')
                    ON DUPLICATE KEY UPDATE
                        dias_trabajados = VALUES(dias_trabajados),
                        total_percepciones = VALUES(total_percepciones),
                        total_deducciones = VALUES(total_deducciones),
                        total_neto = VALUES(total_neto),
                        estatus = 'aprobada'
                ");
            }
            $mensaje = "Nómina calculada para el periodo " . $periodo["clave_periodo"] . ".";
        }
    } elseif (isset($_POST["marcar_pagada"])) {
        $idNom = (int)$_POST["id_nomina"];
        $conexion->query("UPDATE nominas SET estatus = 'pagada', fecha_pago = NOW() WHERE id_nomina = $idNom");
        $mensaje = "Nómina marcada como pagada.";
    }
}

$periodos = $conexion->query("SELECT * FROM periodos_nomina ORDER BY id_periodo DESC");
$nominas = $conexion->query("
    SELECT n.*, p.clave_periodo, e.codigo_empleado, CONCAT(e.nombre, ' ', e.apellido_paterno) AS emp
    FROM nominas n
    JOIN periodos_nomina p ON n.id_periodo = p.id_periodo
    JOIN empleados e ON n.id_empleado = e.id_empleado
    ORDER BY n.id_nomina DESC
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Nómina - Capital Humano</title>
  <link rel="stylesheet" href="estilos.css">
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <div class="marca">
      <div class="marca-titulo">Capital Humano</div>
      <div class="marca-sub">Nómina · Asistencia · Vacaciones</div>
    </div>
    <nav class="nav-lista">
      <a href="index.php">Resumen general</a>
      <a href="empleados.php">Empleados</a>
      <a href="asistencias.php">Asistencias</a>
      <a href="vacaciones.php">Vacaciones</a>
      <a href="nomina.php" class="activo">Nómina</a>
      <a href="reportes.php">Reportes PDF</a>
    </nav>
  </aside>

  <main class="contenido">
    <header class="encabezado">
      <div>
        <h1>Cálculo de nómina</h1>
        <p>Procesamiento por periodo, percepciones, deducciones y pagos</p>
      </div>
      <div class="fila-acciones">
        <a href="simular.php?volver=nomina.php" class="btn btn-simular">Simular movimientos</a>
      </div>
    </header>

    <?php if ($mensaje): ?>
      <div class="alerta"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Calcular nómina por periodo</h2>
      </div>
      <form method="POST" class="fila-acciones">
        <input type="hidden" name="calcular_nomina" value="1">
        <select name="id_periodo" required style="max-width: 340px;">
          <?php while ($p = $periodos->fetch_assoc()): ?>
            <option value="<?= $p['id_periodo'] ?>"><?= htmlspecialchars($p['clave_periodo'] . ' (' . $p['fecha_inicio'] . ' a ' . $p['fecha_fin'] . ')') ?></option>
          <?php endwhile; ?>
        </select>
        <button type="submit" class="btn btn-primario">Calcular nómina</button>
      </form>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Nóminas generadas</h2>
      </div>
      <div class="tabla-responsive">
        <table>
          <thead>
            <tr>
              <th>Periodo</th><th>Empleado</th><th>Días</th><th>Percepciones</th><th>Deducciones</th><th>Neto</th><th>Estatus</th><th>Acción</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($n = $nominas->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($n['clave_periodo']) ?></td>
              <td><?= htmlspecialchars($n['codigo_empleado'] . ' - ' . $n['emp']) ?></td>
              <td><?= $n['dias_trabajados'] ?></td>
              <td>$<?= number_format((float)$n['total_percepciones'], 2) ?></td>
              <td>$<?= number_format((float)$n['total_deducciones'], 2) ?></td>
              <td><strong>$<?= number_format((float)$n['total_neto'], 2) ?></strong></td>
              <td><span class="pill"><?= htmlspecialchars($n['estatus']) ?></span></td>
              <td>
                <?php if ($n['estatus'] !== 'pagada'): ?>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="marcar_pagada" value="1">
                    <input type="hidden" name="id_nomina" value="<?= $n['id_nomina'] ?>">
                    <button type="submit" class="btn btn-secundario">Marcar pagada</button>
                  </form>
                <?php else: ?>
                  <span class="pill">Pagada</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</div>
</body>
</html>