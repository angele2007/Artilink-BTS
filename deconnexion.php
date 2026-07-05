<?php
// ================================================
//  deconnexion.php
//  Détruit la session et redirige vers l'accueil
// ================================================

require_once 'config.php';

// Vide toutes les variables de session
$_SESSION = [];

// Détruit la session côté serveur
session_destroy();

// Retour à l'accueil
redirect('index.php');
