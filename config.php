<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "ginasio_pagamentos";

$mysql = new mysqli($host, $user, $pass, $dbname);

if ($mysql->connect_error) {
    die("Erro na ligação à base de dados: " . $mysql->connect_error);
}

$mysql->set_charset("utf8mb4");

if (!function_exists('e')) {
    function e($texto) {
        return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('verificarLogin')) {
    function verificarLogin() {
        if (!isset($_SESSION['utilizador_id'])) {
            header("Location: login.php");
            exit();
        }
    }
}

if (!function_exists('nomeMes')) {
    function nomeMes($mes) {
        $meses = [
            1 => 'Janeiro',
            2 => 'Fevereiro',
            3 => 'Março',
            4 => 'Abril',
            5 => 'Maio',
            6 => 'Junho',
            7 => 'Julho',
            8 => 'Agosto',
            9 => 'Setembro',
            10 => 'Outubro',
            11 => 'Novembro',
            12 => 'Dezembro'
        ];

        return $meses[(int)$mes] ?? '';
    }
}
?>