<?php
require_once "config.php";
verificarLogin();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cliente_id = isset($_POST["cliente_id"]) ? (int)$_POST["cliente_id"] : 0;

    $mes = isset($_POST["mes"]) ? (int)$_POST["mes"] : (int)date("m");
    $ano = isset($_POST["ano"]) ? (int)$_POST["ano"] : (int)date("Y");
    $pesquisa = $_POST["pesquisa"] ?? "";
    $filtro_estado = $_POST["filtro_estado"] ?? "todos";

    if ($cliente_id > 0) {
        $stmt = $mysql->prepare("
            UPDATE clientes
            SET socio_fundador = CASE
                WHEN socio_fundador = 1 THEN 0
                ELSE 1
            END
            WHERE id = ?
        ");

        $stmt->bind_param("i", $cliente_id);
        $stmt->execute();
    }

    $url = "pagamentos.php?mes=" . $mes .
           "&ano=" . $ano .
           "&pesquisa=" . urlencode($pesquisa) .
           "&filtro_estado=" . urlencode($filtro_estado);

    header("Location: " . $url);
    exit();
}

header("Location: pagamentos.php");
exit();
?>