<?php

namespace App\Controller;

use App\Abstracts\AbstractController2;
use App\Services\MembershipYear;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ReportsController extends AbstractController2
{
    private const int SEARCH_LIMIT = 250;

    private const array SEARCH_FIELDS = [
        'all' => 'All Fields',
        'Full_Name' => 'Full Name',
        'First_Name' => 'First Name',
        'Last_Name' => 'Last Name',
        'AdminID' => 'AdminID',
        'Email' => 'Email',
        'CertificationDesc' => 'Certification',
    ];

    /**
     * ReportsController constructor.
     *
     * @throws Exception
     */
    public function __construct(RequestStack $requestStack)
    {
        parent::__construct($requestStack);
    }

    /**
     *
     * @param Request $request
     * @return RedirectResponse|Response
     *
     * @throws \Doctrine\DBAL\Exception
     */
#[Route("/reports", name: "reports")]
    public function index(Request $request): RedirectResponse|Response
{
        if (!$this->isAuthorized()) {
            return $this->redirectToRoute('logon');
        }

        $this->logStamp($request);
        $session = $this->request->getSession();
        $this->user = $session->get('user');

        return $this->renderPage();
    }

    /**
     * Export the current search results as an Excel (.xlsx) file.
     *
     * @throws \Doctrine\DBAL\Exception
     * @throws Exception
     */
    #[Route("/reports/export", name: "reports_export")]
    public function exportSearch(Request $request): RedirectResponse|Response
    {
        if (!$this->isAuthorized()) {
            return $this->redirectToRoute('logon');
        }

        $this->logStamp($request);
        $session = $this->request->getSession();
        $this->user = $session->get('user');

        $isCsv = $request->query->getBoolean('csv');
        if ($isCsv) {
            $criteria = $session->get('csv_search_criteria');
            if (!is_array($criteria) || empty($criteria)) {
                return $this->redirectToRoute('reports');
            }
            $results = $this->dw->searchCompositeRefCertsByCsv(
                $this->getUserKey(),
                $criteria,
                self::SEARCH_LIMIT
            );
        } else {
            $field = (string) $request->query->get('field', 'all');
            if (!array_key_exists($field, self::SEARCH_FIELDS)) {
                $field = 'all';
            }

            $query = trim((string) $request->query->get('q', ''));
            if ('' === $query) {
                return $this->redirectToRoute('reports');
            }

            $results = $this->dw->searchCompositeRefCerts(
                $this->getUserKey(),
                $field,
                $query,
                self::SEARCH_LIMIT
            );
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Search Results');

        if (empty($results)) {
            $sheet->setCellValue('A1', 'There were no records found for this search.');
        } else {
            $headers = array_keys($results[0]);
            $headers[] = 'Health & Safety';
            $data = [$headers];

            foreach ($results as $row) {
                $values = [];
                foreach ($row as $value) {
                    $values[] = $value;
                }
                $values[] = $this->isHealthComplete($row) ? 'COMPLETE' : '';
                $data[] = $values;
            }

            $sheet->fromArray($data, null, 'A1');

            $colCount = count($headers);
            $lastCol = Coordinate::stringFromColumnIndex($colCount);
            $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
            $sheet->freezePane('A2');
            $sheet->setSelectedCells('A2');

            for ($col = 1; $col <= $colCount; ++$col) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
            }
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        ob_start();
        $writer->save('php://output');
        $xlsxContent = ob_get_clean();

        $userParts = explode(' ', (string) $this->user->name);
        $u = strtoupper(str_replace('/', '', end($userParts)));
        $ts = (new DateTime('now', new DateTimeZone('America/Los_Angeles')))->format('Ymd_His');
        $filename = "SearchResults.{$u}.{$ts}.xlsx";

        $response = new Response($xlsxContent);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$filename.'"');
        $response->headers->set('Set-Cookie', 'fileDownload=true; path=/');

        return $response;
    }

    /**
     * Export AdminID, First Name, Last Name, and Email as CSV.
     * When the search query is blank (and not a CSV upload export), outputs only the header row.
     *
     * @throws \Doctrine\DBAL\Exception
     * @throws Exception
     */
    #[Route("/reports/export-csv", name: "reports_export_csv")]
    public function exportCsv(Request $request): RedirectResponse|Response
    {
        if (!$this->isAuthorized()) {
            return $this->redirectToRoute('logon');
        }

        $this->logStamp($request);
        $session = $this->request->getSession();
        $this->user = $session->get('user');

        $results = [];
        $isCsv = $request->query->getBoolean('csv');
        if ($isCsv) {
            $criteria = $session->get('csv_search_criteria');
            if (is_array($criteria) && !empty($criteria)) {
                $results = $this->dw->searchCompositeRefCertsByCsv(
                    $this->getUserKey(),
                    $criteria,
                    self::SEARCH_LIMIT
                );
            }
        } else {
            $query = trim((string) $request->query->get('q', ''));
            if ('' !== $query) {
                $field = (string) $request->query->get('field', 'all');
                if (!array_key_exists($field, self::SEARCH_FIELDS)) {
                    $field = 'all';
                }

                $results = $this->dw->searchCompositeRefCerts(
                    $this->getUserKey(),
                    $field,
                    $query,
                    self::SEARCH_LIMIT
                );
            }
        }

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['AdminID', 'First Name', 'Last Name', 'Email'], ',', '"', '\\');

        foreach ($results as $row) {
            fputcsv($stream, [
                $row['AdminID'] ?? '',
                $row['First_Name'] ?? '',
                $row['Last_Name'] ?? '',
                $row['Email'] ?? '',
            ], ',', '"', '\\');
        }

        rewind($stream);
        $csvContent = stream_get_contents($stream);
        fclose($stream);

        $userParts = explode(' ', (string) $this->user->name);
        $u = strtoupper(str_replace('/', '', end($userParts)));
        $ts = (new DateTime('now', new DateTimeZone('America/Los_Angeles')))->format('Ymd_His');
        $filename = "Volunteers.{$u}.{$ts}.csv";

        $response = new Response($csvContent);
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$filename.'"');
        $response->headers->set('Set-Cookie', 'fileDownload=true; path=/');

        return $response;
    }

    /**
     * Upload a CSV file and search matching records using AdminID, First Name, Last Name, and Email headers.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    #[Route("/reports/upload-csv", name: "reports_upload_csv", methods: ["POST"])]
    public function uploadCsv(Request $request): RedirectResponse|Response
    {
        if (!$this->isAuthorized()) {
            return $this->redirectToRoute('logon');
        }

        $this->logStamp($request);
        $session = $this->request->getSession();
        $this->user = $session->get('user');

        $search = [
            'submitted' => true,
            'field' => 'all',
            'fields' => self::SEARCH_FIELDS,
            'query' => '',
            'results' => [],
            'details' => [],
            'headers' => [],
            'truncated' => false,
            'limit' => self::SEARCH_LIMIT,
            'isCsvUpload' => true,
            'csvFilename' => '',
            'csvError' => null,
        ];

        $file = $request->files->get('csv_file');
        if (null === $file || !$file->isValid()) {
            $search['csvError'] = 'Please choose a valid CSV file to upload.';
            return $this->renderPage($search);
        }

        $search['csvFilename'] = $file->getClientOriginalName();
        $handle = fopen($file->getPathname(), 'r');
        if (false === $handle) {
            $search['csvError'] = 'Could not read the uploaded CSV file.';
            return $this->renderPage($search);
        }

        $rawHeaders = fgetcsv($handle, 0, ',', '"', '\\');
        if (!is_array($rawHeaders) || empty($rawHeaders)) {
            fclose($handle);
            $search['csvError'] = 'The uploaded CSV file is empty.';
            return $this->renderPage($search);
        }

        // Strip UTF-8 BOM from first header if present
        $rawHeaders[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeaders[0]);

        $colMap = [
            'adminid' => null,
            'first_name' => null,
            'last_name' => null,
            'email' => null,
        ];

        foreach ($rawHeaders as $idx => $hdr) {
            $norm = strtolower(trim((string) preg_replace('/[\s_]+/', ' ', (string) $hdr)));
            if (in_array($norm, ['adminid', 'admin id'], true)) {
                $colMap['adminid'] = $idx;
            } elseif (in_array($norm, ['first name', 'firstname'], true)) {
                $colMap['first_name'] = $idx;
            } elseif (in_array($norm, ['last name', 'lastname'], true)) {
                $colMap['last_name'] = $idx;
            } elseif (in_array($norm, ['email', 'email address'], true)) {
                $colMap['email'] = $idx;
            }
        }

        if (null === $colMap['adminid'] && null === $colMap['first_name'] && null === $colMap['last_name'] && null === $colMap['email']) {
            fclose($handle);
            $search['csvError'] = 'CSV must include at least one of the following headers: AdminID, First Name, Last Name, Email.';
            return $this->renderPage($search);
        }

        $criteria = [
            'adminIds' => [],
            'emails' => [],
            'namePairs' => [],
            'firstNames' => [],
            'lastNames' => [],
        ];

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $adminId = null !== $colMap['adminid'] ? trim((string) ($row[$colMap['adminid']] ?? '')) : '';
            $firstName = null !== $colMap['first_name'] ? trim((string) ($row[$colMap['first_name']] ?? '')) : '';
            $lastName = null !== $colMap['last_name'] ? trim((string) ($row[$colMap['last_name']] ?? '')) : '';
            $email = null !== $colMap['email'] ? trim((string) ($row[$colMap['email']] ?? '')) : '';

            if ('' !== $adminId) {
                $criteria['adminIds'][] = $adminId;
            }
            if ('' !== $email) {
                $criteria['emails'][] = $email;
            }
            if ('' !== $firstName && '' !== $lastName) {
                $criteria['namePairs'][] = [$firstName, $lastName];
            } elseif ('' !== $firstName) {
                $criteria['firstNames'][] = $firstName;
            } elseif ('' !== $lastName) {
                $criteria['lastNames'][] = $lastName;
            }
        }
        fclose($handle);

        $hasCriteria = !empty($criteria['adminIds'])
            || !empty($criteria['emails'])
            || !empty($criteria['namePairs'])
            || !empty($criteria['firstNames'])
            || !empty($criteria['lastNames']);

        if (!$hasCriteria) {
            $search['csvError'] = 'No searchable values were found in the uploaded CSV file.';
            return $this->renderPage($search);
        }

        $session->set('csv_search_criteria', $criteria);

        $rawResults = $this->dw->searchCompositeRefCertsByCsv(
            $this->getUserKey(),
            $criteria,
            self::SEARCH_LIMIT + 1
        );

        if (count($rawResults) > self::SEARCH_LIMIT) {
            $search['truncated'] = true;
            $rawResults = array_slice($rawResults, 0, self::SEARCH_LIMIT);
        }

        [$results, $details] = $this->enrichSearchResults($rawResults);
        $search['results'] = $results;
        $search['details'] = $details;
        $search['headers'] = !empty($results) ? array_keys($results[0]) : [];

        return $this->renderPage($search);
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    public function renderPage(?array $searchOverride = null): Response
    {
        $search = $searchOverride ?? $this->handleSearch();

        $content = [
            'admin' => $this->user->admin,
            'user' => $this->user->name,
            'notes' => $this->dw->getReportNotes(),
            'search' => $search,
            'content' => $this->renderContent(),
            'message' => null,
        ];

        $content = array_merge($content, $this->getBaseContent());

        return $this->render('reports.html.twig', $content);
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    protected function handleSearch(): array
    {
        $this->request->getSession()->remove('csv_search_criteria');

        $field = (string) $this->request->query->get('field', 'all');
        if (!array_key_exists($field, self::SEARCH_FIELDS)) {
            $field = 'all';
        }

        $submitted = $this->request->query->has('q');
        $query = trim((string) $this->request->query->get('q', ''));
        $results = [];
        $details = [];
        $truncated = false;

        if ($submitted && '' !== $query) {
            $rawResults = $this->dw->searchCompositeRefCerts(
                $this->getUserKey(),
                $field,
                $query,
                self::SEARCH_LIMIT + 1
            );

            if (count($rawResults) > self::SEARCH_LIMIT) {
                $truncated = true;
                $rawResults = array_slice($rawResults, 0, self::SEARCH_LIMIT);
            }

            [$results, $details] = $this->enrichSearchResults($rawResults);
        }

        return [
            'submitted' => $submitted,
            'field' => $field,
            'fields' => self::SEARCH_FIELDS,
            'query' => $query,
            'results' => $results,
            'details' => $details,
            'headers' => !empty($results) ? array_keys($results[0]) : [],
            'truncated' => $truncated,
            'limit' => self::SEARCH_LIMIT,
            'isCsvUpload' => false,
            'csvFilename' => '',
            'csvError' => null,
        ];
    }

    /**
     * Enrich raw search rows with extra certifications and view-modal details.
     *
     * @param array[] $rawResults
     * @return array{0: array[], 1: array[]}
     */
    private function enrichSearchResults(array $rawResults): array
    {
        $results = [];
        $details = [];
        $extraCertsMap = $this->dw->getVolunteerExtraCertifications($rawResults);

        foreach ($rawResults as $row) {
            $adminId = trim((string) ($row['AdminID'] ?? ''));
            $first = mb_strtolower(trim((string) ($row['First_Name'] ?? '')));
            $last = mb_strtolower(trim((string) ($row['Last_Name'] ?? '')));

            $extraCerts = [];
            if ('' !== $adminId && isset($extraCertsMap["id:$adminId"])) {
                $extraCerts = $extraCertsMap["id:$adminId"];
            } elseif ('' !== $first && '' !== $last && isset($extraCertsMap["name:$first|$last"])) {
                $extraCerts = $extraCertsMap["name:$first|$last"];
            }

            $results[] = $row;
            $details[] = $this->buildRecordDetail($row, $extraCerts);
        }

        return [$results, $details];
    }

    private function buildRecordDetail(array $row, array $extraCerts = []): array
    {
        $firstName = (string) ($row['First_Name'] ?? '');
        $lastName = (string) ($row['Last_Name'] ?? '');
        $fullName = trim($firstName.' '.$lastName);
        $sar = (string) ($row['SAR'] ?? $row['sar'] ?? '');
        $season = (string) ($row['MY'] ?? '');
        $adminId = (string) ($row['AdminID'] ?? '');
        $gender = (string) ($row['Gender'] ?? '');
        $email = (string) ($row['Email'] ?? '');
        $certDesc = (string) ($row['CertificationDesc'] ?? '');
        $certDate = (string) ($row['CertificationDate'] ?? $row['Certification_Date'] ?? '');

        $dobRaw = (string) ($row['DOB'] ?? '');
        $dobDisplay = $dobRaw;
        if ('' !== $dobRaw) {
            $dobObj = date_create($dobRaw);
            if (false !== $dobObj) {
                $age = $dobObj->diff(new DateTimeImmutable('today'))->y;
                $dobDisplay = $dobObj->format('m/d/Y')." (Age $age)";
            }
        }

        $healthComplete = $this->isHealthComplete($row);

        $basicInfo = [
            ['label' => 'Last Name', 'value' => $lastName],
            ['label' => 'First Name', 'value' => $firstName],
            ['label' => 'Gender', 'value' => $gender],
            ['label' => 'Season', 'value' => $season, 'isOldSeason' => MembershipYear::isOlderThanOneYear($season)],
            ['label' => 'DOB', 'value' => $dobDisplay],
            ['label' => 'Email', 'value' => $email, 'isEmail' => '' !== $email],
            ['label' => 'Referee Grade', 'value' => $certDesc],
            ['label' => 'Referee Grade Obtained', 'value' => $certDate],
            [
                'label' => 'Health and Safety',
                'value' => $healthComplete ? 'Complete' : 'Incomplete',
                'isBadge' => true,
                'badgeClass' => $healthComplete ? 'crs-badge-complete' : 'crs-badge-incomplete',
            ],
            ['label' => 'SAR', 'value' => $sar],
        ];

        $excludedKeys = [
            'First_Name', 'Last_Name', 'Gender', 'MY', 'DOB', 'Email',
            'CertificationDesc', 'CertificationDate', 'Certification_Date',
            'SAR', 'sar', 'AdminID', 'Section', 'Area', 'Region',
        ];

        $labelOverrides = [
            'Risk_Submit_Date' => 'Risk Submit Date',
            'Risk_Status' => 'Risk Status',
            'Risk_Expire_Date' => 'Risk Expiration Date',
            'Safe_Haven_Date' => 'AYSO Safe Haven Uploaded',
            'LiveScan_Date' => 'CA Mandated Fingerprinting Uploaded',
            'Concussion_Awareness_Date' => 'Concussion Awareness Uploaded',
            'SafeSport_Date' => 'SafeSport Uploaded',
            'SafeSport_Expire_Date' => 'SafeSport Expiration Date',
            'Sudden_Cardiac_Arrest_Date' => 'Sudden Cardiac Arrest Uploaded',
        ];

        $certifications = [];
        $credentials = [];

        foreach ($row as $key => $value) {
            if (in_array($key, $excludedKeys, true)) {
                continue;
            }
            $strVal = is_scalar($value) ? trim((string) $value) : '';
            $label = $labelOverrides[$key] ?? str_replace('_', ' ', $key);

            if (preg_match('/assessor|evaluator|instructor/i', $key) && !preg_match('/uploaded|verified/i', $key)) {
                if ('' !== $strVal) {
                    $certifications[] = ['label' => $label, 'value' => $strVal];
                }
                continue;
            }

            if (preg_match('/risk|safe_?haven|livescan|fingerprint|concussion|safesport|cardiac|verified|uploaded|date|status/i', $key)) {
                $credentials[] = ['label' => $label, 'value' => '' !== $strVal ? $strVal : '—'];
            }
        }

        foreach ($extraCerts as $cert) {
            $certifications[] = $cert;
        }

        // Sort certifications alphabetically by label and deduplicate exact matches
        $seenCerts = [];
        $uniqueCerts = [];
        foreach ($certifications as $cert) {
            $key = mb_strtolower($cert['label']);
            if (!isset($seenCerts[$key])) {
                $seenCerts[$key] = true;
                $uniqueCerts[] = $cert;
            }
        }
        // Order certifications: Assessor (1), Instructor (2), Instructor Evaluator (3), other (4)
        $certRank = static function (string $label): int {
            if (false !== stripos($label, 'assessor')) {
                return 1;
            }
            if (false !== stripos($label, 'evaluator')) {
                return 3;
            }
            if (false !== stripos($label, 'instructor')) {
                return 2;
            }
            return 4;
        };

        usort($uniqueCerts, static function (array $a, array $b) use ($certRank): int {
            $rankDiff = $certRank($a['label']) <=> $certRank($b['label']);
            return 0 !== $rankDiff ? $rankDiff : strcasecmp($a['label'], $b['label']);
        });

        return [
            'fullName' => $fullName,
            'sar' => $sar,
            'season' => $season,
            'isOldSeason' => MembershipYear::isOlderThanOneYear($season),
            'adminId' => $adminId,
            'basicInfo' => $basicInfo,
            'certifications' => $uniqueCerts,
            'credentials' => $credentials,
        ];
    }

    private function isHealthComplete(array $row): bool
    {
        $dobRaw = (string) ($row['DOB'] ?? '');
        $isAdult = true;
        if ('' !== $dobRaw) {
            $dobObj = date_create($dobRaw);
            if (false !== $dobObj) {
                $isAdult = $dobObj->diff(new DateTimeImmutable('today'))->y >= 18;
            }
        }

        $safeHaven = (string) ($row['Safe_Haven_Date'] ?? '');
        $concussion = (string) ($row['Concussion_Awareness_Date'] ?? '');
        $sca = (string) ($row['Sudden_Cardiac_Arrest_Date'] ?? '');
        $riskStatus = (string) ($row['Risk_Status'] ?? '');
        $safeSport = (string) ($row['SafeSport_Date'] ?? '');

        return '' !== $safeHaven
            && '' !== $concussion
            && '' !== $sca
            && !in_array($riskStatus, ['Expired', 'None'], true)
            && (!$isAdult || '' !== $safeSport);
    }

    protected function getUserKey(): string
    {
        if ($this->user->admin) {
            return '%%';
        }

        $parts = explode(' ', $this->user->name);
        $userKey = end($parts);

        return '10' == $userKey ? '1' : $userKey;
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    protected function renderContent(): ?string
    {
        $html = null;

        $u = $this->user->name;
        $html .= '<div id="reports">';
        $html .= "<h3>Available reports for $u</h3>\n";
        $html .= "<ul class=\"indent\">\n";

        $reports = $this->dw->getReports();
        foreach ($reports as $report) {
            $report = (object) $report;
            if (!$report->admin || $this->user->admin) {
                try { // handle possible exception if database table report differs from defined routes
                    $href = $this->generateUrl($report->key);
                    $notes = empty($report->notes) ? null : "<span style='font-weight:normal'> ($report->notes)</span>";

                    $html .= "<li><h3><a  href=\"$href\" class=\"reportDownload\" >$report->text</a>$notes</h3></li>\n";
                } catch (Exception) {
                }
            }
        }

        $html .= "</ul>\n";
        $html .= "<hr>\n";
        $hrefEnd = $this->generateUrl('end');

        $html .= "<div class=\"center\">\n";
        $html .= "<a href=\"$hrefEnd\" class=\"btn btn-primary btn-sm\">Log Off</a>\n";
        $html .= "</div>\n";

        return $html;
    }
}
