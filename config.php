<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$base = 'mondedesartisants';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$base;charset=utf8mb4",
        $user,
        $pass
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erreur BDD : " . $e->getMessage());
}

function e($texte) {
    return htmlspecialchars($texte ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect($page) {
    header("Location: $page");
    exit;
}

function estConnecte() {
    return isset($_SESSION['user_id']);
}

function estArtisan() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'artisan';
}

function requiertConnexion() {
    if (!estConnecte()) {
        header('Location: connexion.php');
        exit;
    }
}

function requiertArtisan() {
    if (!estConnecte() || !estArtisan()) {
        header('Location: connexion.php');
        exit;
    }
}