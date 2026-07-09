<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../vendor/fpdf/fpdf.php';

checkLogin();

// ─── Espèce (obligatoire : un PDF est toujours généré pour une seule espèce) ─
$espece_id = intval($_GET['espece_id'] ?? 0);

if ($espece_id <= 0) {
    header('Location: rapports.php');
    exit();
}

$stmt = $pdo->prepare('SELECT * FROM especes WHERE id = ?');
$stmt->execute([$espece_id]);
$espece = $stmt->fetch();

if (!$espece) {
    header('Location: rapports.php');
    exit();
}

// ─── Filtres ───────────────────────────────────────────────────────────────
$filter_lot_id = intval($_GET['lot_filter'] ?? 0);
$date_debut = $_GET['date_debut'] ?? '';
$date_fin   = $_GET['date_fin']   ?? '';

// ─── Requête — toujours restreinte à l'espèce sélectionnée ────────────────
$query  = "SELECT aa.*, at.nom_aliment, l.nom_lot
           FROM aliments_achats aa
           JOIN aliments_types  at ON aa.aliment_id = at.id
           JOIN lots l ON aa.lot_id = l.id
           WHERE l.espece_id = ?";
$params = [$espece_id];

if ($filter_lot_id > 0) {
    $query .= ' AND aa.lot_id = ?';
    $params[] = $filter_lot_id;
}
if (!empty($date_debut)) { $query .= ' AND aa.date_achat >= ?'; $params[] = $date_debut; }
if (!empty($date_fin))   { $query .= ' AND aa.date_achat <= ?'; $params[] = $date_fin;   }
$query .= ' ORDER BY aa.date_achat DESC';

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $achats = $stmt->fetchAll();
} catch (Exception $e) {
    die('Erreur base de données : ' . $e->getMessage());
}

$total_general = array_sum(array_column($achats, 'cout_total'));

$par_aliment = [];
$par_lot     = [];
foreach ($achats as $a) {
    $lot_label = $a['nom_lot'];
    $par_aliment[$a['nom_aliment']] = ($par_aliment[$a['nom_aliment']] ?? 0) + $a['cout_total'];
    $par_lot[$lot_label]            = ($par_lot[$lot_label]            ?? 0) + $a['cout_total'];
}

// ─── Classe PDF personnalisée ──────────────────────────────────────────────
class LtargPDF extends FPDF
{
    // Palette LTARG
    const BLUE_R  = 59;  const BLUE_G  = 130; const BLUE_B  = 246;
    const DARK_R  = 31;  const DARK_G  = 41;  const DARK_B  = 55;
    const GRAY_R  = 107; const GRAY_G  = 114; const GRAY_B  = 128;
    const LIGHT_R = 243; const LIGHT_G = 244; const LIGHT_B = 246;
    const GREEN_R = 16;  const GREEN_G = 185; const GREEN_B = 129;
    const WHITE_R = 255; const WHITE_G = 255; const WHITE_B = 255;

    private $reportTitle = 'Rapport de Depenses';
    private $generatedAt = '';
    public $footerEspece = '';

    public function __construct($especeNom = '') {
        parent::__construct('P', 'mm', 'A4');
        $this->generatedAt = date('d/m/Y a H:i');
        $this->footerEspece = $especeNom;
        $this->SetMargins(15, 15, 15);
        $this->SetAutoPageBreak(true, 20);
    }

    // En-tête de chaque page
    public function Header() {
        // Barre bleue en haut
        $this->SetFillColor(self::BLUE_R, self::BLUE_G, self::BLUE_B);
        $this->Rect(0, 0, 210, 18, 'F');

        // Logo textuel (LTARG)
        $this->SetFont('Arial', 'B', 14);
        $this->SetTextColor(self::WHITE_R, self::WHITE_G, self::WHITE_B);
        $this->SetXY(15, 4);
        $this->Cell(30, 10, 'LTARG', 0, 0, 'L');

        // Titre du rapport
        $this->SetFont('Arial', '', 9);
        $this->SetXY(0, 5);
        $this->Cell(195, 8, $this->reportTitle, 0, 0, 'R');

        // Ligne de séparation légère sous le header
        $this->SetDrawColor(self::BLUE_R, self::BLUE_G, self::BLUE_B);
        $this->SetLineWidth(0.3);

        $this->SetXY(15, 22);
        $this->SetTextColor(self::DARK_R, self::DARK_G, self::DARK_B);
        $this->Ln(4);
    }

    // Pied de page
    public function Footer() {
        $this->SetY(-15);
        $this->SetFillColor(self::LIGHT_R, self::LIGHT_G, self::LIGHT_B);
        $this->Rect(0, $this->GetY() - 2, 210, 20, 'F');

        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(self::GRAY_R, self::GRAY_G, self::GRAY_B);
        $this->Cell(90, 10, 'LTARG - Rapport ' . $this->footerEspece, 0, 0, 'L');
        $this->Cell(0, 10, 'Genere le ' . $this->generatedAt . '  |  Page ' . $this->PageNo() . '/{nb}', 0, 0, 'R');
    }

    // Titre de section
    public function SectionTitle($text) {
        $this->Ln(5);
        $this->SetFillColor(self::BLUE_R, self::BLUE_G, self::BLUE_B);
        $this->Rect(15, $this->GetY(), 3, 7, 'F');
        $this->SetX(21);
        $this->SetFont('Arial', 'B', 11);
        $this->SetTextColor(self::DARK_R, self::DARK_G, self::DARK_B);
        $this->Cell(0, 7, $text, 0, 1, 'L');
        $this->Ln(2);
    }

    // Cartes de statistiques (3 côte à côte)
    public function StatCards($cards) {
        $cardW   = 57;
        $cardH   = 22;
        $gap     = 4;
        $startX  = 15;
        $y       = $this->GetY();

        foreach ($cards as $i => $card) {
            $x = $startX + $i * ($cardW + $gap);

            // Fond de la carte
            $this->SetFillColor(self::LIGHT_R, self::LIGHT_G, self::LIGHT_B);
            $this->SetDrawColor(220, 220, 220);
            $this->SetLineWidth(0.3);
            $this->RoundedRect($x, $y, $cardW, $cardH, 2, 'FD');

            // Étiquette
            $this->SetFont('Arial', '', 7);
            $this->SetTextColor(self::GRAY_R, self::GRAY_G, self::GRAY_B);
            $this->SetXY($x + 3, $y + 3);
            $this->Cell($cardW - 6, 5, $card['label'], 0, 1, 'L');

            // Valeur
            $this->SetFont('Arial', 'B', 12);
            $this->SetTextColor(self::DARK_R, self::DARK_G, self::DARK_B);
            $this->SetXY($x + 3, $y + 9);
            $this->Cell($cardW - 6, 10, $card['value'], 0, 1, 'L');
        }
        $this->SetY($y + $cardH + 6);
        $this->SetTextColor(self::DARK_R, self::DARK_G, self::DARK_B);
        $this->SetDrawColor(0, 0, 0);
    }

    // Tableau générique
    public function DataTable($headers, $colWidths, $rows, $aligns = []) {
        // En-têtes
        $this->SetFillColor(self::DARK_R, self::DARK_G, self::DARK_B);
        $this->SetTextColor(self::WHITE_R, self::WHITE_G, self::WHITE_B);
        $this->SetFont('Arial', 'B', 8);
        $this->SetLineWidth(0);

        foreach ($headers as $i => $h) {
            $align = $aligns[$i] ?? 'L';
            $this->Cell($colWidths[$i], 8, $h, 0, 0, $align, true);
        }
        $this->Ln();

        // Lignes de données
        $this->SetFont('Arial', '', 8);
        $fill = false;
        foreach ($rows as $row) {
            // Saut de page si nécessaire
            if ($this->GetY() > 265) {
                $this->AddPage();
                // Réafficher les en-têtes
                $this->SetFillColor(self::DARK_R, self::DARK_G, self::DARK_B);
                $this->SetTextColor(self::WHITE_R, self::WHITE_G, self::WHITE_B);
                $this->SetFont('Arial', 'B', 8);
                foreach ($headers as $i => $h) {
                    $this->Cell($colWidths[$i], 8, $h, 0, 0, $aligns[$i] ?? 'L', true);
                }
                $this->Ln();
                $this->SetFont('Arial', '', 8);
            }

            $this->SetFillColor($fill ? 248 : 255, $fill ? 249 : 255, $fill ? 250 : 255);
            $this->SetTextColor(self::DARK_R, self::DARK_G, self::DARK_B);

            foreach ($row as $i => $val) {
                $isBold = isset($val['bold']) && $val['bold'];
                $text   = is_array($val) ? ($val['text'] ?? '') : $val;
                $align  = $aligns[$i] ?? 'L';
                if ($isBold) $this->SetFont('Arial', 'B', 8);
                $this->Cell($colWidths[$i], 7, $text, 0, 0, $align, true);
                if ($isBold) $this->SetFont('Arial', '', 8);
            }
            $this->Ln();
            $fill = !$fill;
        }

        // Ligne séparatrice finale
        $this->SetDrawColor(200, 200, 200);
        $this->SetLineWidth(0.3);
        $this->Line(15, $this->GetY(), 195, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(0, 0, 0);
        $this->Ln(3);
    }

    // Rectangle arrondi (FPDF n'en a pas nativement)
    public function RoundedRect($x, $y, $w, $h, $r, $style = '') {
        $k = $this->k;
        $hp = $this->h;
        if ($style === 'F') $op = 'f';
        elseif ($style === 'FD' || $style === 'DF') $op = 'B';
        else $op = 'S';

        $MyArc = 4/3 * (sqrt(2) - 1);
        $this->_out(sprintf(
            '%.2F %.2F m',
            ($x + $r) * $k, ($hp - $y) * $k
        ));
        $xc = $x + $w - $r; $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - $y) * $k));
        $this->_Arc($xc + $r * $MyArc, $yc - $r, $xc + $r, $yc - $r * $MyArc, $xc + $r, $yc);
        $xc = $x + $w - $r; $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - $yc) * $k));
        $this->_Arc($xc + $r, $yc + $r * $MyArc, $xc + $r * $MyArc, $yc + $r, $xc, $yc + $r);
        $xc = $x + $r; $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - ($y + $h)) * $k));
        $this->_Arc($xc - $r * $MyArc, $yc + $r, $xc - $r, $yc + $r * $MyArc, $xc - $r, $yc);
        $xc = $x + $r; $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $x * $k, ($hp - $yc) * $k));
        $this->_Arc($xc - $r, $yc - $r * $MyArc, $xc - $r * $MyArc, $yc - $r, $xc, $yc - $r);
        $this->_out($op);
    }

    private function _Arc($x1, $y1, $x2, $y2, $x3, $y3) {
        $h = $this->h;
        $this->_out(sprintf(
            '%.2F %.2F %.2F %.2F %.2F %.2F c',
            $x1 * $this->k, ($h - $y1) * $this->k,
            $x2 * $this->k, ($h - $y2) * $this->k,
            $x3 * $this->k, ($h - $y3) * $this->k
        ));
    }
}

// ─── Construction du PDF ──────────────────────────────────────────────────
$especeNomPdf = preg_replace('/[^\x20-\x7E]/', '', $espece['nom']); // FPDF (Arial) ne gère pas l'UTF-8/emoji
$pdf = new LtargPDF($especeNomPdf);
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetFont('Arial', '', 10);

// --- Page de titre ---
$pdf->SetY(28);
$pdf->SetFont('Arial', 'B', 18);
$pdf->SetTextColor(31, 41, 55);
$pdf->Cell(0, 12, 'Rapport de Depenses d\'Alimentation - ' . $especeNomPdf, 0, 1, 'C');
$pdf->SetFont('Arial', '', 10);
$pdf->SetTextColor(107, 114, 128);
$pdf->Cell(0, 6, 'LTARG - Espece : ' . $especeNomPdf, 0, 1, 'C');

// Filtres appliqués
if ($filter_lot_id > 0 || !empty($date_debut) || !empty($date_fin)) {
    $pdf->Ln(2);
    $pdf->SetFont('Arial', 'I', 8);
    $filtresTxt = 'Filtres : ';
    if ($filter_lot_id > 0) {
        $filtresTxt .= 'Lot #' . $filter_lot_id . '  ';
    }
    if (!empty($date_debut)) $filtresTxt .= 'Du ' . date('d/m/Y', strtotime($date_debut)) . '  ';
    if (!empty($date_fin))   $filtresTxt .= 'Au ' . date('d/m/Y', strtotime($date_fin));
    $pdf->Cell(0, 5, $filtresTxt, 0, 1, 'C');
}

$pdf->Ln(6);

// --- Cartes de stats ---
$pdf->StatCards([
    ['label' => 'Nombre d\'achats',  'value' => number_format(count($achats))],
    ['label' => 'Depenses totales',  'value' => number_format($total_general, 0) . ' FCFA'],
    ['label' => 'Depense moyenne',   'value' => (count($achats) > 0
        ? number_format($total_general / count($achats), 0) : '0') . ' FCFA'],
]);

// --- Section : par aliment ---
$pdf->SectionTitle('Depenses par type d\'aliment');

$rowsAliment = [];
arsort($par_aliment);
foreach ($par_aliment as $nom => $total) {
    $nb  = count(array_filter($achats, fn($a) => $a['nom_aliment'] === $nom));
    $pct = $total_general > 0 ? number_format(($total / $total_general) * 100, 1) : '0.0';
    $rowsAliment[] = [
        $nom,
        $nb . ' achat(s)',
        number_format($total, 0) . ' FCFA',
        $pct . '%',
    ];
}
// Ligne total
$rowsAliment[] = [
    ['text' => 'TOTAL', 'bold' => true],
    ['text' => count($achats) . ' achat(s)', 'bold' => true],
    ['text' => number_format($total_general, 0) . ' FCFA', 'bold' => true],
    ['text' => '100%', 'bold' => true],
];

$pdf->DataTable(
    ['Aliment', 'Nb achats', 'Total (FCFA)', '% du total'],
    [70, 35, 55, 20],
    $rowsAliment,
    ['L', 'C', 'R', 'R']
);

// --- Section : par lot ---
$pdf->SectionTitle('Depenses par lot');

$rowsLot = [];
arsort($par_lot);
foreach ($par_lot as $label => $total) {
    $nb  = count(array_filter($achats, fn($a) => $a['nom_lot'] === $label));
    $pct = $total_general > 0 ? number_format(($total / $total_general) * 100, 1) : '0.0';
    $rowsLot[] = [
        $label,
        $nb . ' achat(s)',
        number_format($total, 0) . ' FCFA',
        $pct . '%',
    ];
}
$rowsLot[] = [
    ['text' => 'TOTAL', 'bold' => true],
    ['text' => count($achats) . ' achat(s)', 'bold' => true],
    ['text' => number_format($total_general, 0) . ' FCFA', 'bold' => true],
    ['text' => '100%', 'bold' => true],
];

$pdf->DataTable(
    ['Lot', 'Nb achats', 'Total (FCFA)', '% du total'],
    [70, 35, 55, 20],
    $rowsLot,
    ['L', 'C', 'R', 'R']
);

// --- Section : détail complet ---
$pdf->SectionTitle('Detail de tous les achats');

$rowsDetail = [];
foreach ($achats as $a) {
    $rowsDetail[] = [
        date('d/m/Y', strtotime($a['date_achat'])),
        strimw($a['nom_lot'], 18, '...'),
        strimw($a['nom_aliment'], 20, '...'),
        number_format($a['quantite'], 2) . ' kg',
        number_format($a['prix_unitaire'], 0),
        number_format($a['cout_total'],    0),
        strimw($a['fournisseur'] ?? '-', 16, '...'),
    ];
}
$rowsDetail[] = [
    ['text' => '', 'bold' => true],
    ['text' => '', 'bold' => true],
    ['text' => '', 'bold' => true],
    ['text' => '', 'bold' => true],
    ['text' => 'TOTAL GENERAL', 'bold' => true],
    ['text' => number_format($total_general, 0), 'bold' => true],
    ['text' => '', 'bold' => true],
];

$pdf->DataTable(
    ['Date', 'Lot', 'Aliment', 'Qte', 'P.U.', 'Total', 'Fournisseur'],
    [20, 32, 32, 18, 24, 26, 26],
    $rowsDetail,
    ['C', 'L', 'L', 'R', 'R', 'R', 'L']
);

// --- Téléchargement ---
$especeSlug = preg_replace('/[^A-Za-z0-9_-]/', '', str_replace(' ', '_', $especeNomPdf));
$filename = 'Rapport_Depenses_' . ($especeSlug !== '' ? $especeSlug . '_' : '') . date('Y-m-d_H-i') . '.pdf';
$pdf->Output('D', $filename);
