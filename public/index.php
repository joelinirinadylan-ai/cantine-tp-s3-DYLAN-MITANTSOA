<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

Flight::route('POST /annuler/@id', function () {
    $pdo = Database::connexion();
    $stmt = $pdo->prepare('UPDATE reservations SET reservations.status = :status WHERE id = :id'); $stmt->execute([':status' => 'annulee', ':id' => $id]); 
    echo $stmt;
    
    // Flight::render('accueil', [
    //     'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
    //     'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
    //     'message' => $message,        // texte affiché en haut de page
    //     'type' => $type,       // 'succes' ou 'erreur'
    //     'saisie' => [],           // valeurs à remettre dans le formulaire
    //     'dateJour' => '2026-03-02',
    // ]);
});

// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).
Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();
    $client = $donnees['client'] ?? ''; 
    $menu = $donnees['menu'] ?? '';
    $couverts = $donnees['couverts'] ?? '';
    $date_debut = $donnees['date_debut'] ?? '';
    $date_fin = $donnees['date_fin'] ?? '';
    $date_jour = $donnees['date_jour'] ?? '';
    $montant = 0;
    $message = null;
    $type = 'succes';

    
    str_replace(' ', '', $client); 
    if (strlen($client) <= 0 || strlen($client) > 40) { 
        $message = 'R1 : Erreur, le nom du client est invalide'; $type = 'erreur'; 
    } 

    $couverts = (int)$couverts; 
    if ($couverts < 1 || $couverts > 50) { 
        $message = 'R1 : Erreur, le nombre de couverts rentré est invalide'; 
        $type = 'erreur'; 
    } 
    
    $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code'); $stmt->execute([':code' => $menu]); 
    $prix = $stmt->fetchColumn(); 
    if (!$prix) { 
        $message = 'R1 : Erreur, le menu rentré ne figure pas parmis ceux proposé'; 
        $type = 'erreur'; 
    }

    try {
        $date_a = new DateTime($date_debut);
        $date_b = new DateTime($date_fin);
        $ecart = (int) $date_a->diff($date_b)->format('%r%a');
        $date_a = DateTime::createFromFormat('Y-m-d', $date_debut);
        $date_b = DateTime::createFromFormat('Y-m-d', $date_fin);
        $date_c = DateTime::createFromFormat('Y-m-d', $date_jour);

        $valide_a = $date_a !== false && $date_a->format('Y-m-d') === $date_debut;
        $valide_b = $date_b !== false && $date_b->format('Y-m-d') === $date_fin;
        $valide_c = $date_c !== false && $date_c->format('Y-m-d') === $date_jour;

        $validation = $valide_a + $valide_b + $valide_c;
        if ($validation < 3) {
            $message = 'R2 : Erreur, la date rentré est invalide';
            $type = 'erreur';
        }
        if ($ecart <= 0) {
            $message = 'R2 : Erreur, La date de fin est avant la date de début';
            $type = 'erreur';
        }
        if ($ecart >= 5) {
            $message = 'R2 : Erreur, La durée est  plus de 5 jours';
            $type = 'erreur';
        }
        $date_c = new DateTime($date_jour);
        $ecart2 = (int) $date_a->diff($date_c)->format('%r%a');
        if ($ecart <= 2) {
            $message = 'R3 : Erreur, Le premier jour doit tomber au moins 2 jours après la date du jour';
            $type = 'erreur';
        }
    } catch (Exception $e) {
        $message = 'R2 : Erreur, la date rentré est invalide';
        $type = 'erreur';
    }

    $stmt = $pdo->prepare("select sum(couverts) as couverts from reservations where date_debut <= :debut and date_fin >= :fin and statut != 'annulee'");
    $stmt->execute([':debut' => $date_debut, ':fin' => $date_fin]);
    $couverts_commandes = $stmt->fetch();
    if (($couverts_commandes['couverts'] + $couverts) > 120) {
        $message = 'R4 : Erreur, les couverts demandees depasse les 120';
        $type = 'erreur';
    }
    

    if ($type == 'succes') {
        $stmt = $pdo->prepare('INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation) VALUES (:client, :menu, :couverts, :date_debut, :date_fin, :montant, :statut, :date_reservation)');
        $stmt->execute([
                ':client' => $client,
                ':menu' => $menu,
                ':couverts' => $couverts,
                ':date_debut' => $date_debut,
                ':date_fin' => $date_fin,
                ':montant' => 0,
                ':statut' => 'confirmee',
                ':date_reservation' => $date_jour
            ]);
    }
    
    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,        // texte affiché en haut de page
        'type' => $type,       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);

});

Flight::start();