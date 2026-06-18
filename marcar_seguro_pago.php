<?php
require_once "config.php";
verificarLogin();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cliente_id = isset($_POST["cliente_id"]) ? (int)$_POST["cliente_id"] : 0;
    $ano = isset($_POST["ano"]) ? (int)$_POST["ano"] : (int)date("Y");
    $mes = isset($_POST["mes"]) ? (int)$_POST["mes"] : (int)date("m");

    $voltar_url = $_POST["voltar_url"] ?? "";

    if ($cliente_id > 0) {

        /* Verifica se o seguro já está pago */
        $stmt = $mysql->prepare("
            SELECT id
            FROM seguros_pagamentos
            WHERE cliente_id = ?
            AND ano = ?
            AND estado = 'Pago'
            LIMIT 1
        ");

        $stmt->bind_param("ii", $cliente_id, $ano);
        $stmt->execute();
        $resultado = $stmt->get_result();

        /* Se já estava pago, remove e volta para não pago */
        if ($resultado && $resultado->num_rows > 0) {
            $stmt = $mysql->prepare("
                DELETE FROM seguros_pagamentos
                WHERE cliente_id = ?
                AND ano = ?
            ");

            $stmt->bind_param("ii", $cliente_id, $ano);
            $stmt->execute();

        } else {

            /* Buscar valor do seguro */
            $valor = 20.00;

            $resValor = $mysql->query("
                SELECT COALESCE(preco_normal, preco, 20.00) AS valor_seguro
                FROM planos
                WHERE codigo = 'S'
                LIMIT 1
            ");

            if ($resValor && $resValor->num_rows > 0) {
                $linhaValor = $resValor->fetch_assoc();
                $valor = (float)$linhaValor["valor_seguro"];
            }

            /* Marcar seguro como pago */
            $estado = "Pago";
            $data_pagamento = date("Y-m-d H:i:s");

            $sql = "
                INSERT INTO seguros_pagamentos 
                    (cliente_id, ano, valor, estado, data_pagamento)
                VALUES 
                    (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    valor = VALUES(valor),
                    estado = VALUES(estado),
                    data_pagamento = VALUES(data_pagamento)
            ";

            $stmt = $mysql->prepare($sql);
            $stmt->bind_param("iidss", $cliente_id, $ano, $valor, $estado, $data_pagamento);
            $stmt->execute();
        }
    }

    /* Voltar para a página onde estava */
    if ($voltar_url !== "") {
        header("Location: " . $voltar_url);
        exit();
    }

    if (!empty($_SERVER["HTTP_REFERER"])) {
        header("Location: " . $_SERVER["HTTP_REFERER"]);
        exit();
    }

    header("Location: pagamentos.php?mes=" . $mes . "&ano=" . $ano);
    exit();
}

header("Location: pagamentos.php");
exit();
?>