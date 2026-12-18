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

Flight::route('GET /', function () {
    afficher();
});



Flight::route('POST /reserver', function () {
    $d = Flight::request()->data->getData();
    $client   = trim((string) ($d['client'] ?? ''));
    $menu     = (string) ($d['menu'] ?? '');
    $couverts = (string) ($d['couverts'] ?? '');
    $debutTxt = (string) ($d['date_debut'] ?? '');
    $finTxt   = (string) ($d['date_fin'] ?? '');
    $jourTxt  = (string) ($d['date_jour'] ?? '');
    $saisie = [
        'client' => $client,
        'menu' => $menu,
        'couverts' => $couverts,
        'date_debut' => $debutTxt,
        'date_fin' => $finTxt
    ];

    $erreur = function (string $msg) use ($saisie, $jourTxt): void {
        afficher($msg, 'erreur', $saisie, $jourTxt);
    };

    $pdo = Database::connexion();



    $jour  = lireDate($jourTxt);
    $debut = lireDate($debutTxt);
    $fin   = lireDate($finTxt);
    if ($jour === null) {
        $erreur('R2 : la date du jour est invalide (format AAAA-MM-JJ).');
        return;
    }
    if ($debut === null || $fin === null) {
        $erreur('R2 : les dates doivent exister et être au format AAAA-MM-JJ.');
        return;
    }
    if ($fin < $debut) {
        $erreur('R2 : la date de fin ne peut pas être avant la date de début.');
        return;
    }
    $nbJours = ecartJours($debut, $fin) + 1;
    if ($nbJours > 5) {
        $erreur('R2 : la durée est de 5 jours au maximum.');
        return;
    }

    
    $montant = calculerMontant($couverts, $nbJours, $prix, $ecart);
    $stmt = $pdo->prepare(
        "INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES (:client, :menu, :couverts, :debut, :fin, :montant, 'confirmee', :jour)"
    );
    $stmt->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':debut' => $debutTxt,
        ':fin' => $finTxt,
        ':montant' => $montant,
        ':jour' => $jourTxt,
    ]);

    afficher('Réservation enregistrée. Montant : ' . ariary($montant) . '.', 'succes', [], $jourTxt);
});



Flight::start();