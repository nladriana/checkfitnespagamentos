<?php
require_once "config.php";
verificarLogin();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cliente_id = isset($_POST["cliente_id"]) ? (int)$_POST["cliente_id"] : 0;
    $mes = isset($_POST["mes"]) ? (int)$_POST["mes"] : (int)date("m");
    $ano = isset($_POST["ano"]) ? (int)$_POST["ano"] : (int)date("Y");
    $acao = $_POST["acao"] ?? "adicionar";

    $voltar_url = $_POST["voltar_url"] ?? "pagamentos.php?mes=$mes&ano=$ano";

    if ($cliente_id > 0) {

        if ($acao === "apagar_extras") {
            $stmt = $mysql->prepare("
                DELETE FROM extras_pagamentos
                WHERE cliente_id = ?
                AND mes = ?
                AND ano = ?
            ");

            $stmt->bind_param("iii", $cliente_id, $mes, $ano);
            $stmt->execute();
        }

        if ($acao === "adicionar") {
            $descricao = trim($_POST["descricao"] ?? "");
            $valor = str_replace(",", ".", $_POST["valor"] ?? "0");
            $valor = is_numeric($valor) ? (float)$valor : 0;

            if ($descricao !== "" && $valor > 0) {
                $stmt = $mysql->prepare("
                    INSERT INTO extras_pagamentos
                    (cliente_id, mes, ano, descricao, valor)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->bind_param("iiisd", $cliente_id, $mes, $ano, $descricao, $valor);
                $stmt->execute();
            }
        }
    }

    header("Location: " . $voltar_url);
    exit();
}

header("Location: pagamentos.php");
exit();
?>