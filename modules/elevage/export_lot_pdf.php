<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../vendor/fpdf/fpdf.php';

checkLogin();

$lot_id = intval($_GET['id'] ?? 0);
if ($lot_id <= 0) {
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

try {
    // Récupérer le lot + son espèce
    $stmt = $pdo->prepare('SELECT l.*, e.nom AS espece_nom, e.unite_animal FROM lots l JOIN especes e ON e.id = l.espece_id WHERE l.id = ?');
    $stmt->execute([$lot_id]);
    $lot = $stmt->fetch();

    if (!$lot) { header('Location: ' . BASE_URL . '/modules/especes/index.php'); exit(); }

    $unite = $lot['unite_animal'];
    $uniteMaj = ucfirst($unite);

    // Suivi quotidien
    $stmt = $pdo->prepare('SELECT * FROM suivi_quotidien WHERE lot_id = ? ORDER BY date_suivi ASC');
    $stmt->execute([$lot_id]);
    $suivi = $stmt->fetchAll();

    // Aliments achetés
    $stmt = $pdo->prepare("SELECT aa.*, at.nom_aliment
                           FROM aliments_achats aa
                           JOIN aliments_types at ON aa.aliment_id = at.id
                           WHERE aa.lot_id = ? ORDER BY aa.date_achat DESC");
    $stmt->execute([$lot_id]);
    $aliments = $stmt->fetchAll();

    $total_aliments = array_sum(array_column($aliments, 'cout_total'));

    // Dépenses personnalisées
    $stmt = $pdo->prepare("SELECT * FROM depenses_personnalisees WHERE lot_id = ? ORDER BY date_depense DESC");
    $stmt->execute([$lot_id]);
    $depenses_perso = $stmt->fetchAll();
    $total_depenses_perso = array_sum(array_column($depenses_perso, 'cout_total'));

    // Ventes
    $stmt = $pdo->prepare('SELECT * FROM ventes WHERE lot_id = ? ORDER BY date_vente DESC');
    $stmt->execute([$lot_id]);
    $ventes = $stmt->fetchAll();
    $total_recettes   = array_sum(array_column($ventes, 'montant_total'));
    $total_ventes_qty = array_sum(array_column($ventes, 'quantite_vendue'));

    // Mortalité = somme cumulée des morts journaliers
    $mortalite = 0;
    if (!empty($suivi)) {
        $mortalite = array_sum(array_column($suivi, 'quantite_morte'));
    }
    $cout_achat       = floatval($lot['cout_achat'] ?? 0);
    $total_depenses   = $cout_achat + $total_aliments + $total_depenses_perso;
    $benefice_net     = $total_recettes - $total_depenses;
    $marge_pct        = $total_depenses > 0 ? round(($benefice_net / $total_depenses) * 100, 1) : 0;

    $vivants      = max(0, $lot['quantite_initiale'] - $mortalite - $total_ventes_qty);
    $taux_survie  = $lot['quantite_initiale'] > 0
        ? number_format((($vivants + $total_ventes_qty) / $lot['quantite_initiale']) * 100, 1) : '0.0';
    $taux_mortalite = $lot['quantite_initiale'] > 0
        ? number_format(($mortalite / $lot['quantite_initiale']) * 100, 1) : '0.0';

} catch (Exception $e) {
    die('Erreur : ' . $e->getMessage());
}

// ─── Classe PDF ────────────────────────────────────────────────────────────
class LotPDF extends FPDF
{
    private $lotName = '';
    private $especeNom = '';

    public function setLotName($n) { $this->lotName = $n; }
    public function setEspeceNom($n) { $this->especeNom = $n; }

    public function Header() {
        $this->SetFillColor(59, 130, 246);
        $this->Rect(0, 0, 210, 18, 'F');

        $this->SetFont('Arial', 'B', 13);
        $this->SetTextColor(255, 255, 255);
        $this->SetXY(15, 4);
        $this->Cell(60, 10, 'LTARG', 0, 0, 'L');

        $this->SetFont('Arial', '', 8);
        $this->SetXY(0, 5);
        $this->Cell(195, 8, 'Fiche de lot : ' . $this->lotName, 0, 0, 'R');

        $this->SetY(22);
    }

    public function Footer() {
        $this->SetY(-14);
        $this->SetFillColor(243, 244, 246);
        $this->Rect(0, $this->GetY() - 2, 210, 18, 'F');
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(107, 114, 128);
        $this->Cell(90, 10, 'LTARG - Gestion ' . $this->especeNom, 0, 0, 'L');
        $this->Cell(0, 10,
            'Genere le ' . date('d/m/Y a H:i') . '  |  Page ' . $this->PageNo() . '/{nb}',
            0, 0, 'R');
    }

    public function SectionTitle($txt) {
        $this->Ln(5);
        $this->SetFillColor(59, 130, 246);
        $this->Rect(15, $this->GetY(), 3, 7, 'F');
        $this->SetX(21);
        $this->SetFont('Arial', 'B', 11);
        $this->SetTextColor(31, 41, 55);
        $this->Cell(0, 7, $txt, 0, 1, 'L');
        $this->Ln(2);
    }

    public function InfoRow($label, $value) {
        $this->SetFont('Arial', 'B', 9);
        $this->SetTextColor(107, 114, 128);
        $this->SetX(15);
        $this->Cell(55, 7, $label, 0, 0, 'L');
        $this->SetFont('Arial', '', 9);
        $this->SetTextColor(31, 41, 55);
        $this->Cell(0, 7, $value, 0, 1, 'L');
    }

    public function StatRow($items) {
        $w = (210 - 30) / count($items);
        $y = $this->GetY();
        foreach ($items as $i => $item) {
            $x = 15 + $i * $w;
            $this->SetFillColor(243, 244, 246);
            $this->SetDrawColor(229, 231, 235);
            $this->SetLineWidth(0.3);
            $this->Rect($x, $y, $w - 3, 20, 'FD');

            $this->SetFont('Arial', '', 7);
            $this->SetTextColor(107, 114, 128);
            $this->SetXY($x + 3, $y + 2);
            $this->Cell($w - 8, 5, $item['label'], 0, 1);

            $this->SetFont('Arial', 'B', 11);
            $this->SetTextColor(31, 41, 55);
            $this->SetXY($x + 3, $y + 8);
            $this->Cell($w - 8, 10, $item['value'], 0, 1);
        }
        $this->SetY($y + 24);
    }

    public function DataTable($headers, $colW, $rows, $aligns = []) {
        $this->SetFillColor(31, 41, 55);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8);
        foreach ($headers as $i => $h) {
            $this->Cell($colW[$i], 8, $h, 0, 0, $aligns[$i] ?? 'L', true);
        }
        $this->Ln();

        $fill = false;
        $this->SetFont('Arial', '', 8);
        foreach ($rows as $row) {
            if ($this->GetY() > 265) {
                $this->AddPage();
                $this->SetFillColor(31, 41, 55);
                $this->SetTextColor(255, 255, 255);
                $this->SetFont('Arial', 'B', 8);
                foreach ($headers as $i => $h) {
                    $this->Cell($colW[$i], 8, $h, 0, 0, $aligns[$i] ?? 'L', true);
                }
                $this->Ln();
                $this->SetFont('Arial', '', 8);
            }
            $this->SetFillColor($fill ? 248 : 255, $fill ? 249 : 255, $fill ? 250 : 255);
            $this->SetTextColor(31, 41, 55);
            foreach ($row as $i => $val) {
                $bold = is_array($val) && !empty($val['bold']);
                $text = is_array($val) ? ($val['text'] ?? '') : $val;
                if ($bold) $this->SetFont('Arial', 'B', 8);
                $this->Cell($colW[$i], 7, $text, 0, 0, $aligns[$i] ?? 'L', true);
                if ($bold) $this->SetFont('Arial', '', 8);
            }
            $this->Ln();
            $fill = !$fill;
        }
        $this->SetDrawColor(200, 200, 200);
        $this->SetLineWidth(0.3);
        $this->Line(15, $this->GetY(), 195, $this->GetY());
        $this->Ln(3);
    }
}

// ─── Construction PDF ──────────────────────────────────────────────────────
$pdf = new LotPDF();
$pdf->AliasNbPages();
$pdf->setLotName($lot['nom_lot']);
$pdf->setEspeceNom($lot['espece_nom']);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 20);
$pdf->AddPage();

// Titre
$pdf->SetY(26);
$pdf->SetFont('Arial', 'B', 16);
$pdf->SetTextColor(31, 41, 55);
$pdf->Cell(0, 10, 'Fiche de Lot : ' . $lot['nom_lot'], 0, 1, 'C');
$pdf->Ln(4);

// Infos générales
$pdf->SectionTitle('Informations generales');
$pdf->InfoRow('Espece :', $lot['espece_nom']);
$pdf->InfoRow('Date de debut :', date('d/m/Y', strtotime($lot['date_debut'])));
$pdf->InfoRow('Quantite initiale :', number_format($lot['quantite_initiale']) . ' ' . $unite . 's');
$pdf->InfoRow('Statut :', $lot['statut'] === 'en_cours' ? 'En cours' : 'Termine');
if ($lot['statut'] === 'termine' && !empty($lot['date_fin'])) {
    $pdf->InfoRow('Date de fin :', date('d/m/Y', strtotime($lot['date_fin'])));
}
if (!empty($lot['notes'])) {
    $pdf->InfoRow('Notes :', $lot['notes']);
}
$pdf->Ln(2);

// Stats
$pdf->SectionTitle('Statistiques du lot');
$pdf->StatRow([
    ['label' => $uniteMaj . 's initiaux', 'value' => number_format($lot['quantite_initiale'])],
    ['label' => 'Total morts',       'value' => number_format($mortalite) . ' (' . $taux_mortalite . '%)'],
    ['label' => 'Vivants actuels',   'value' => number_format($vivants)],
    ['label' => 'Taux de survie',    'value' => $taux_survie . '%'],
]);
$pdf->StatRow([
    ['label' => 'Achat ' . $unite . 's',   'value' => number_format($cout_achat, 0) . ' FCFA'],
    ['label' => 'Dep. alimentation',    'value' => number_format($total_aliments, 0) . ' FCFA'],
    ['label' => 'Dep. diverses',        'value' => number_format($total_depenses_perso, 0) . ' FCFA'],
    ['label' => 'TOTAL DEPENSES',       'value' => number_format($total_depenses, 0) . ' FCFA'],
]);
$pdf->StatRow([
    ['label' => 'Recettes ventes',      'value' => number_format($total_recettes, 0) . ' FCFA'],
    ['label' => $uniteMaj . 's vendus',  'value' => number_format($total_ventes_qty)],
    ['label' => 'BENEFICE / PERTE',     'value' => ($benefice_net >= 0 ? '+' : '') . number_format($benefice_net, 0) . ' FCFA'],
    ['label' => 'MARGE',                'value' => ($marge_pct >= 0 ? '+' : '') . $marge_pct . '%'],
]);

// Suivi quotidien
if (!empty($suivi)) {
    $pdf->SectionTitle('Suivi quotidien');
    $rowsSuivi = [];
    foreach ($suivi as $s) {
        $rowsSuivi[] = [
            date('d/m/Y', strtotime($s['date_suivi'])),
            number_format($s['quantite_vivante'] ?? 0),
            number_format($s['quantite_morte']   ?? 0),
            $s['poids_moyen'] ? number_format($s['poids_moyen'], 2) . ' kg' : '-',
            strimw($s['observations'] ?? '-', 40, '...'),
        ];
    }
    $pdf->DataTable(
        ['Date', 'Vivants', 'Morts', 'Poids moy.', 'Observations'],
        [28, 22, 22, 28, 80],
        $rowsSuivi,
        ['C', 'C', 'C', 'C', 'L']
    );
}

// Achats d'aliments
if (!empty($aliments)) {
    $pdf->SectionTitle('Achats d\'aliments');
    $rowsAlim = [];
    foreach ($aliments as $a) {
        $rowsAlim[] = [
            date('d/m/Y', strtotime($a['date_achat'])),
            strimw($a['nom_aliment'], 20, '...'),
            number_format($a['quantite'], 2) . ' kg',
            number_format($a['prix_unitaire'], 0),
            number_format($a['cout_total'], 0),
            strimw($a['fournisseur'] ?? '-', 18, '...'),
        ];
    }
    $rowsAlim[] = [
        '', '',
        ['text' => '', 'bold' => true],
        ['text' => 'TOTAL', 'bold' => true],
        ['text' => number_format($total_aliments, 0), 'bold' => true],
        '',
    ];
    $pdf->DataTable(
        ['Date', 'Aliment', 'Qte', 'P.U. FCFA', 'Total FCFA', 'Fournisseur'],
        [26, 40, 22, 26, 28, 38],
        $rowsAlim,
        ['C', 'L', 'R', 'R', 'R', 'L']
    );
}

// Dépenses personnalisées
if (!empty($depenses_perso)) {
    $pdf->SectionTitle('Depenses personnalisees (medicaments, main d\'oeuvre, etc.)');
    $rowsPerso = [];
    foreach ($depenses_perso as $dp) {
        $rowsPerso[] = [
            date('d/m/Y', strtotime($dp['date_depense'])),
            strimw($dp['nom_depense'], 35, '...'),
            number_format($dp['quantite'], 2) . ' ' . ($dp['unite'] ?? 'unite'),
            number_format($dp['prix_unitaire'], 0),
            number_format($dp['cout_total'], 0),
        ];
    }
    $rowsPerso[] = [
        '', '',
        ['text' => '', 'bold' => true],
        ['text' => 'TOTAL', 'bold' => true],
        ['text' => number_format($total_depenses_perso, 0), 'bold' => true],
    ];
    $pdf->DataTable(
        ['Date', 'Designation', 'Quantite', 'P.U. FCFA', 'Total FCFA'],
        [26, 60, 32, 28, 34],
        $rowsPerso,
        ['C', 'L', 'R', 'R', 'R']
    );
}

// Ventes
if (!empty($ventes)) {
    $pdf->SectionTitle('Ventes de ' . $unite . 's');
    $rowsVentes = [];
    foreach ($ventes as $v) {
        $rowsVentes[] = [
            date('d/m/Y', strtotime($v['date_vente'])),
            number_format($v['quantite_vendue']),
            number_format($v['prix_unitaire'], 0),
            number_format($v['montant_total'], 0),
            strimw($v['acheteur'] ?? '-', 25, '...'),
        ];
    }
    $rowsVentes[] = [
        '',
        ['text' => number_format($total_ventes_qty), 'bold' => true],
        ['text' => 'TOTAL', 'bold' => true],
        ['text' => number_format($total_recettes, 0), 'bold' => true],
        '',
    ];
    $pdf->DataTable(
        ['Date', 'Qte vendue', 'Prix/' . $unite, 'Montant FCFA', 'Acheteur'],
        [26, 26, 30, 36, 62],
        $rowsVentes,
        ['C', 'C', 'R', 'R', 'L']
    );
}

$filename = 'Fiche_Lot_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $lot['nom_lot']) . '_' . date('Y-m-d') . '.pdf';
$pdf->Output('D', $filename);
