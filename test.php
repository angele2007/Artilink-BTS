<?php
echo "PHP fonctionne !";

require_once 'config.php';

echo "Config chargé !";

if (estConnecte()) {
    echo "Connecté";
} else {
    echo "Non connecté";
}