<?php
require_once "conexion.php";

$volver = $_GET["volver"] ?? "index.php";
$permitidos = ["index.php", "empleados.php", "asistencias.php", "nomina.php", "vacaciones.php", "reportes.php"];
if (!in_array($volver, $permitidos, true)) {
    $volver = "index.php";
}

$conexion->begin_transaction();
try {
    // 1. Obtener departamento y puesto válidos
    $puestoRow = $conexion->query("SELECT id_puesto, id_departamento, salario_base_mensual FROM puestos WHERE activo = TRUE ORDER BY id_puesto ASC LIMIT 1")->fetch_assoc();
    if (!$puestoRow) {
        throw new Exception("No hay puestos activos registrados.");
    }

    // 2. Generar un empleado simulado único
    $sufijo = rand(100, 999) . substr((string)time(), -3);
    $codigo = "SIM-" . $sufijo;
    $nombres = ["Elena", "Mateo", "Camila", "Sebastián", "Andrea", "Emiliano"];
    $apellidos = ["Ríos", "Navarro", "Mendoza", "Delgado", "Vargas", "Castro"];
    $nombre = $nombres[array_rand($nombres)];
    $paterno = $apellidos[array_rand($apellidos)];
    $email = strtolower($nombre . "." . $paterno . "." . $sufijo . "@simulacion.local");
    $rfc = "SIM" . substr((string)rand(100000, 999999), 0, 6) . "S" . substr($sufijo, -2);
    $nss = "99" . str_pad((string)rand(100000000, 999999999), 9, "0", STR_PAD_LEFT);
    $fechaIngreso = date("Y-m-d");
    $idDepto = (int)$puestoRow["id_departamento"];
    $idPuesto = (int)$puestoRow["id_puesto"];
    $salarioDiario = round(((float)$puestoRow["salario_base_mensual"]) / 30, 2);

    $stmtEmp = $conexion->prepare("
        INSERT INTO empleados (
            codigo_empleado, nombre, apellido_paterno, apellido_materno,
            email, telefono, rfc, nss, fecha_ingreso, fecha_baja,
            id_departamento, id_puesto, salario_diario, estatus
        ) VALUES (?, ?, ?, 'Simulado', ?, '5500000000', ?, ?, ?, NULL, ?, ?, ?, 'activo')
    ");
    $stmtEmp->bind_param("sssssssiid", $codigo, $nombre, $paterno, $email, $rfc, $nss, $fechaIngreso, $idDepto, $idPuesto, $salarioDiario);
    $stmtEmp->execute();
    $idEmpleado = (int)$conexion->insert_id;

    // Saldo inicial de vacaciones para el año actual
    $anioActual = (int)date("Y");
    $stmtSaldo = $conexion->prepare("
        INSERT INTO saldos_vacaciones (id_empleado, anio_periodo, dias_asignados, dias_tomados, dias_pendientes_aprobacion)
        VALUES (?, ?, 12.00, 0.00, 0.00)
    ");
    $stmtSaldo->bind_param("ii", $idEmpleado, $anioActual);
    $stmtSaldo->execute();

    // 3. Obtener un periodo de nómina existente (o crear uno si no existe)
    $periodo = $conexion->query("SELECT * FROM periodos_nomina ORDER BY id_periodo DESC LIMIT 1")->fetch_assoc();
    if (!$periodo) {
        $clave = date("Y-m") . "-SIM";
        $ini = date("Y-m-01");
        $fin = date("Y-m-15");
        $pago = date("Y-m-15");
        $conexion->query("
            INSERT INTO periodos_nomina (clave_periodo, tipo_periodo, fecha_inicio, fecha_fin, fecha_pago, estatus)
            VALUES ('$clave', 'quincenal', '$ini', '$fin', '$pago', 'abierto')
        ");
        $periodo = $conexion->query("SELECT * FROM periodos_nomina WHERE id_periodo = " . (int)$conexion->insert_id)->fetch_assoc();
    }

    $idPeriodo = (int)$periodo["id_periodo"];
    $fechaAsis = $periodo["fecha_inicio"];
    $horasExtra = [0.00, 1.00, 2.00][array_rand([0, 1, 2])];
    $estatusAsis = $horasExtra > 0 ? "puntual" : ["puntual", "retardo"][array_rand([0, 1])];
    $retardo = $estatusAsis === "retardo" ? 10 : 0;

    $stmtAsis = $conexion->prepare("
        INSERT INTO asistencias (id_empleado, fecha, hora_entrada, hora_salida, minutos_retardo, horas_extra, estatus, observaciones)
        VALUES (?, ?, '09:00:00', '18:00:00', ?, ?, ?, 'Movimiento generado por simulación')
    ");
    $stmtAsis->bind_param("isids", $idEmpleado, $fechaAsis, $retardo, $horasExtra, $estatusAsis);
    $stmtAsis->execute();

    // 4. Calcular y registrar nómina para ese empleado en el periodo
    $diasBase = $periodo["tipo_periodo"] === "semanal" ? 7 : ($periodo["tipo_periodo"] === "mensual" ? 30 : 15);
    $sueldo = round($diasBase * $salarioDiario, 2);
    $pagoExtra = round($horasExtra * ($salarioDiario / 8) * 2, 2);
    $percepciones = round($sueldo + $pagoExtra, 2);
    $deducciones = round($percepciones * 0.14, 2);
    $neto = round($percepciones - $deducciones, 2);

    $stmtNom = $conexion->prepare("
        INSERT INTO nominas (id_periodo, id_empleado, dias_trabajados, total_percepciones, total_deducciones, total_neto, estatus)
        VALUES (?, ?, ?, ?, ?, ?, 'aprobada')
    ");
    $diasFloat = (float)$diasBase;
    $stmtNom->bind_param("iidddd", $idPeriodo, $idEmpleado, $diasFloat, $percepciones, $deducciones, $neto);
    $stmtNom->execute();

    $conexion->commit();
    header("Location: " . $volver . "?sim=ok&emp=" . urlencode($codigo . " " . $nombre . " " . $paterno));
    exit;
} catch (Throwable $e) {
    $conexion->rollback();
    header("Location: " . $volver . "?sim=error&msg=" . urlencode($e->getMessage()));
    exit;
}