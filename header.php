<?php
if (!isset($titulo)) {
    $titulo = "Gestão de Pagamentos";
}
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <title><?php echo e($titulo); ?></title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
</head>
<body>

<nav class="navbar">
    <div class="logo">
        CHECK FITNESS<br>
        <span>Gestão de Pagamentos</span>
    </div>

    <div class="menu">
        <a href="dashboard.php">Dashboard</a>
        <a href="clientes.php">Clientes</a>
        <a href="pagamentos.php">Pagamentos</a>
        <a href="precos.php">Preços</a>
        
        <a href="logout.php" class="logout">Sair</a>
    </div>
</nav>

<main class="container">