<!-- <?php

declare(strict_types=1);

require DIR . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', DIR . '/../views');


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

    // R3
    $ecart = ecartJours($jour, $debut);
    if ($ecart < 2) {
        $erreur('R3 : le premier jour doit être au moins 2 jours après la date du jour.');
        return;
    }

    // R4
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(couverts), 0) FROM reservations
         WHERE statut = 'confirmee' AND date_debut <= :jour AND date_fin >= :jour"
    );
    $j = clone $debut;
    for ($i = 0; $i < $nbJours; $i++) {
        $txt = $j->format('Y-m-d');
        $stmt->execute([':jour' => $txt]);
        $deja = (int) $stmt->fetchColumn();
        if ($deja + $couverts > 120) {
            $erreur("R4 : plus assez de places le $txt (déjà $deja, demandés $couverts, maximum 120).");
            return;
        }
        $j->modify('+1 day');
    }

    // Enregistrement (R5, R6, R7 pour le montant)
    $montant = calculerMontant($couverts, $nbJours, $prix, $ecart);
    $stmt = $pdo->prepare(
        "INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES (:client, :menu, :couverts, :debut, :fin, :montant, 'confirmee', :jour)"
    );
    $stmt->execute([
        ':client' => $client, ':menu' => $menu, ':couverts' => $couverts,
        ':debut' => $debutTxt, ':fin' => $finTxt, ':montant' => $montant, ':jour' => $jourTxt,
    ]);

    afficher('Réservation enregistrée. Montant : ' . ariary($montant) . '.', 'succes', [], $jourTxt);
});

// ---------- POST /annuler/@id ----------

Flight::route('POST /annuler/@id', function (string $id) {
    $d = Flight::request()->data->getData();
    $jourTxt = (string) ($d['date_jour'] ?? '');
    $pdo = Database::connexion();

    $jour = lireDate($jourTxt);
    if ($jour === null) {
        afficher('R8 : la date du jour est invalide.', 'erreur', [], $jourTxt);
        return;
    }

    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $r = $stmt->fetch();

    if ($r === false) {
        afficher("R8 : la réservation n° $id n'existe pas.", 'erreur', [], $jourTxt);
        return;
    }
    if ($r['statut'] === 'annulee') {
        afficher("R8 : la réservation n° $id est déjà annulée.", 'erreur', [], $jourTxt);
        return;
    }
    $ecart = ecartJours($jour, new DateTime($r['date_debut']));
    if ($ecart < 0) {
        afficher("R8 : la réservation n° $id a déjà commencé.", 'erreur', [], $jourTxt);
        return;
    }

    $pct = $ecart >= 7 ? 100 : ($ecart >= 3 ? 50 : 0);
    $rembourse = intdiv((int) $r['montant'] * $pct, 100);

    $stmt = $pdo->prepare(
        "UPDATE reservations SET statut = 'annulee', date_annulation = :jour, remboursement = :remb WHERE id = :id"
    );
    $stmt->execute([':jour' => $jourTxt, ':remb' => $rembourse, ':id' => $r['id']]);

    afficher("Réservation n° $id annulée. Remboursement : " . ariary($rembourse) . " ($pct %).", 'succes', [], $jourTxt);
});

Flight::start(); -->