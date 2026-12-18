<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');


function afficher(?string $message = null, string $type = 'succes', array $saisie = [], string $dateJour = '2026-03-02'): void
{
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour,
    ]);
}

function lireDate(string $texte): ?DateTime
{
    $d = DateTime::createFromFormat('!Y-m-d', $texte);
    return ($d !== false && $d->format('Y-m-d') === $texte) ? $d : null;
}

function ecartJours(DateTime $a, DateTime $b): int
{
    return (int) $a->diff($b)->format('%r%a');
}

function ariary(int $n): string
{
    return number_format($n, 0, '', ' ') . ' Ar';
}

// R5, R6, R7 : tout en entiers
function calculerMontant(int $couverts, int $jours, int $prixCouvert, int $ecart): int
{
    $repas = $couverts * $jours;
    $montant = $repas * $prixCouvert;                 // base
    if ($ecart >= 2 && $ecart <= 4) {
        $montant += intdiv($montant, 10);             // majoration express
    }
    if ($repas >= 100) {
        $montant -= intdiv($montant, 10);             // remise grand groupe
    }
    return intdiv($montant + 99, 100) * 100;          // arrondi à la centaine supérieure
}

// ---------- GET / ----------

Flight::route('GET /', function () {
    afficher();
});

// ---------- POST /reserver ----------

Flight::route('POST /reserver', function () {
    $d = Flight::request()->data->getData();
    $client   = trim((string) ($d['client'] ?? ''));
    $menu     = (string) ($d['menu'] ?? '');
    $couverts = (string) ($d['couverts'] ?? '');
    $debutTxt = (string) ($d['date_debut'] ?? '');
    $finTxt   = (string) ($d['date_fin'] ?? '');
    $jourTxt  = (string) ($d['date_jour'] ?? '');
    $saisie = ['client' => $client, 'menu' => $menu, 'couverts' => $couverts,
               'date_debut' => $debutTxt, 'date_fin' => $finTxt];

    $erreur = function (string $msg) use ($saisie, $jourTxt): void {
        afficher($msg, 'erreur', $saisie, $jourTxt);
    };

    $pdo = Database::connexion();

     // R1
    $len = mb_strlen($client);
    if ($len < 1 || $len > 40) {
        $erreur('R1 : le nom du client doit contenir de 1 à 40 caractères.');
        return;
    }
    if (!preg_match('/^[0-9]+$/D', $couverts) || (int) $couverts < 1 || (int) $couverts > 50) {
        $erreur('R1 : le nombre de couverts doit être un entier de 1 à 50.');
        return;
    }
    $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $stmt->execute([':code' => $menu]);
    $prix = $stmt->fetchColumn();
    if ($prix === false) {
        $erreur('R1 : menu inconnu.');
        return;
    }
    $couverts = (int) $couverts;
    $prix = (int) $prix;

    // R2
    

    // R4
   
});

// ---------- POST /annuler/@id ----------



Flight::start();