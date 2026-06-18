<?php
require_once "config.php";

$erro = "";

if (isset($_SESSION["utilizador_id"])) {
    header("Location: dashboard.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $utilizador = trim($_POST["utilizador"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($utilizador === "" || $password === "") {
        $erro = "Preenche o utilizador e a palavra-passe.";
    } else {
        $stmt = $mysql->prepare("
            SELECT id, utilizador, password_hash
            FROM utilizadores
            WHERE utilizador = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $utilizador);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if ($resultado && $resultado->num_rows === 1) {
            $user = $resultado->fetch_assoc();

            if (password_verify($password, $user["password_hash"])) {
                $_SESSION["utilizador_id"] = $user["id"];
                $_SESSION["utilizador"] = $user["utilizador"];

                header("Location: dashboard.php");
                exit();
            } else {
                $erro = "Utilizador ou palavra-passe incorretos.";
            }
        } else {
            $erro = "Utilizador ou palavra-passe incorretos.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <title>Login - Check Fitness Epicenter</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">

    <div class="login-box">
        <h1>CHECK FITNESS EPICENTER</h1>
        <p>Painel de gestão de pagamentos</p>

        <?php if ($erro): ?>
            <div class="alert erro">
                <?php echo e($erro); ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label>Utilizador</label>
            <input 
                type="text" 
                name="utilizador" 
                required
            >

           <label>Palavra-passe</label>

<div class="campo-password">
    <input 
        type="password" 
        name="password" 
        id="password"
        required
    >

    
</div>

            <button type="submit">
                Entrar
            </button>
        </form>
    </div>

    <script>
        function mostrarPasse() {
            const input = document.getElementById("password");
            const botao = document.querySelector(".btn-ver-passe");

            if (input.type === "password") {
                input.type = "text";
                botao.textContent = "🙈";
            } else {
                input.type = "password";
                botao.textContent = "👁";
            }
        }
    </script>

</body>
</html>