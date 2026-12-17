<?php

namespace App\Services;

use App\Abstracts\AbstractExporter2;
use App\Repository\DataWarehouse;
use DateTime;
use DateTimeZone;
use Exception;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

define('xlsxFile2', realpath(__DIR__.'/../../var/xlsx/CompositeRefCerts.xlsx'));

class ExportXl2 extends AbstractExporter2
{
    /* @var DataWarehouse */
    private DataWarehouse $dw;

    private string $outFileName;
    public string $fileExtension;

    private string $uri;

    /**
     * ExportXl constructor.
     *
     * @throws Exception|\Doctrine\DBAL\Exception
     */
    public function __construct(DataWarehouse $dataWarehouse)
    {
        $this->dw = $dataWarehouse;

        $utc = $this->dw->getUpdateTimestamp();
        $ts = new DateTime($utc, new DateTimeZone('UTC'));
        $ts->setTimezone(new DateTimeZone('America/Los_Angeles'));
        $ts = $ts->format('Ymd_His');

        $this->fileExtension = 'xlsx';
        $this->outFileName = 'Report_'.$ts.'.'. $this->fileExtension;
        $this->contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    }

    /**
     * @param Request $request
     * @return BinaryFileResponse|RedirectResponse|Response
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function invoke(Request $request): BinaryFileResponse|RedirectResponse|Response
    {
        $user1 = new stdClass();

        $user1->name = $request->request->get('user');
        $user1->admin = $request->request->get('admin');
        $user1->section = $request->request->get('section');

        $baseURL = $request->request->get('baseURL');

        if ($user1->admin) {
            $userKey = '%%';
        } else {
            $key = explode(' ', $user1->name);
            $userKey = end($key);
            $userKey = '10' == $userKey ? '1' : $userKey;
        }

        $this->uri = $request->attributes->get('_route');

        $limit = $request->query->get('limit');
        $limit = is_null($limit) ? $this->dw->bigLimit() : $limit;

        $this->uri = str_replace('/', '', $this->uri);

        $user = explode(' ', $user1->name);
        $u = strtoupper(str_replace('/', '', end($user)));

        $date = date_create($this->dw->getUpdateTimestamp());
        $shName = 'Updated '.date_format($date, 'Y-M-d');

        switch ($this->uri) {
            case 'ra':
                $this->outFileName = "RefAssessors.$u.$this->outFileName";
                $results = $this->dw->getRefAssessors($userKey, $limit);
                break;
            case 'ri':
                $this->outFileName = "RefInstructors.$u.$this->outFileName";
                $results = $this->dw->getRefInstructors($userKey, $limit);
                break;
            case 'rie':
                $this->outFileName = "RefInstructorEvaluators.$u.$this->outFileName";
                $results = $this->dw->getRefInstructorEvaluators($userKey, $limit);
                break;
            case 'ruc':
                $this->outFileName = "RefUpgradeCandidates.$u.$this->outFileName";
                $results = $this->dw->getRefUpgradeCandidates($userKey, $limit);
                break;
            case 'urr':
                $this->outFileName = "UnregisteredRefs.$u.$this->outFileName";
                $results = $this->dw->getUnregisteredRefs($userKey, $limit);
                break;
                // @codeCoverageIgnoreStart
            case 'rsh':
                $this->outFileName = "MissingSafeHaven.$u.$this->outFileName";
                $results = $this->dw->getSafeHavenRefs($userKey, $limit);
                break;
            case 'rcdc':
                $this->outFileName = "MissingConcussionRefs.$u.$this->outFileName";
                $results = $this->dw->getConcussionRefs($userKey, $limit);
                break;
            case 'rsca':
                $this->outFileName = "MissingSuddenCardiacArrest.$u.$this->outFileName";
                $results = $this->dw->SuddenCardiacArrestRefs($userKey, $limit);
                break;
            case 'rss':
                $this->outFileName = "MissingSafeSport.$u.$this->outFileName";
                $results = $this->dw->getSafeSportRefs($userKey, $limit);
                break;
            case 'rssx':
                $this->outFileName = "SafeSportExpiration.$u.$this->outFileName";
                $results = $this->dw->getSafeSportExpirationRefs($userKey, $limit);
                break;
            case 'rls':
                $this->outFileName = "MissingLiveScan.$u.$this->outFileName";
                $results = $this->dw->getLiveScanRefs($userKey, $limit);
                break;
            case 'newcert':
                $this->outFileName = "NewRefereeCerts.$u.$this->outFileName";
                $users = ['%%', '1'];
                if (in_array($userKey, $users)) {
                    $results = $this->dw->getRefsNewCerts('%%', $limit);
                } else {
                    $results = $this->dw->getRefsNewCerts($userKey, $limit);
                }
                break;
            case 'rxr':
                $this->outFileName = "ExpiredRiskStatus.$u.$this->outFileName";
                $results = $this->dw->getExpiredRiskRefs($userKey);
                break;
            case 'nra':
                if ($user1->admin) {
                    $this->outFileName = "NationalRefAssessors.$u.$this->outFileName";
                    $results = $this->dw->getRefNationalAssessors();
                } else {
                    $results = null;
                }
                break;
                // @codeCoverageIgnoreEnd
            case 'xra':
                if ($user1->admin) {
                    $this->outFileName = 'RefAssessors.1.Report.'. $this->fileExtension;
                    $results = $this->dw->getRefAssessorsReport();
                } else {
                    $results = null;
                }
                break;
            case 'xri':
                if ($user1->admin) {
                    $this->outFileName = 'RefInstructors.1.Report.'. $this->fileExtension;
                    $results = $this->dw->getRefInstructorsReport();
                } else {
                    $results = null;
                }
                break;
            case 'xrie':
                if ($user1->admin) {
                    $this->outFileName = 'RefInstructorEvaluators.1.Report.'. $this->fileExtension;
                    $results = $this->dw->getRefInstructorEvaluatorsReport();
                } else {
                    $results = null;
                }
                break;
            case 'xnra':
                if ($user1->admin) {
                    $this->outFileName = 'NationalRefAssessors.1.Report.'. $this->fileExtension;
                    $results = $this->dw->getRefNationalAssessorsReport();
                } else {
                    $results = null;
                }
                break;
            case 'crct':
                $this->outFileName = "CompositeRefCerts.$u.$this->outFileName";
                $results = $this->dw->getCompositeRefCerts($userKey, $limit);
                break;
                // @codeCoverageIgnoreStart
            default:
                $results = null;
                // @codeCoverageIgnoreEnd
        }

        // generate the response
        if (is_null($results)) {
            return new RedirectResponse($baseURL);
        }

        $filePath = rtrim(sys_get_temp_dir(), '/').'/'.$this->outFileName;
        $content = [];

        if ($user1->section && 'crct' == $this->uri) {
            // @codeCoverageIgnoreStart
            if ('dev' === $_SERVER['APP_ENV']) {
                $this->generateExport($content, $results, $shName);
                $this->writeToFile($filePath, $content[$shName]['data'] ?? []);
            }
            // @codeCoverageIgnoreEnd

            $resolvedPath = realpath(xlsxFile2);
            if (false !== $resolvedPath && file_exists($resolvedPath)) {
                $response = new BinaryFileResponse($resolvedPath);
            } else {
                // @codeCoverageIgnoreStart
                $this->generateExport($content, [], $shName);
                $this->writeToFile($filePath, $content[$shName]['data'] ?? []);
                $response = new BinaryFileResponse($filePath);
                // @codeCoverageIgnoreEnd
            }
        } else {
            $this->generateExport($content, $results, $shName);
            $this->writeToFile($filePath, $content[$shName]['data'] ?? []);
            $response = new BinaryFileResponse($filePath);
        }

        $response->headers->set('Content-Type', $this->contentType);
        $response->headers->set('Content-Disposition', 'attachment; filename='.$this->outFileName);
        $response->headers->set('Set-Cookie', 'fileDownload=true; path=/');

        return $response;

    }

    private function generateExport(&$content, array $certs, string $shName): void
    {
        // @codeCoverageIgnoreStart
        if (empty($certs)) {
            $content[$shName]['data'] = ['There were no records found for this report.'];
            $content[$shName]['options'] = [];

            return;
        }
        // @codeCoverageIgnoreEnd

        // set the header labels
        $rec = (array) $certs[0];

        $labels = [];
        foreach ($rec as $hdr => $val) {
            $labels[] = $hdr;
        }
        if ('crct' == $this->uri) {
            $labels[] = 'Health & Safety';
        }

        $data = [$labels];

        // set the data: 1 record in each row
        foreach ($certs as $cert) {
            $row = [];

            if (!empty($cert)) {
                foreach ($cert as $key => $value) {
                    switch ($key) {
                        case 'First_Name':
                        case 'Last_Name':
                        case 'City':
                            $value = ucwords(strtolower($value));
                            break;
                        case 'Email':
                            $value = strtolower($value);
                            break;
                    }
                    $row[] = $value;
                }
                if ('crct' == $this->uri) {
                    $is_18 = $this->is_18($cert['DOB']);
                    if ('' == $cert['Safe_Haven_Date']
                        or '' == $cert['Concussion_Awareness_Date']
                        or '' == $cert['Sudden_Cardiac_Arrest_Date']
                        or 'Expired' == $cert['Risk_Status']
                        or ($is_18 and '' == $cert['SafeSport_Date'])) {
                        $row[] = '';
                    } else {
                        $row[] = 'COMPLETE';
                    }
                }
            }

            $data[] = $row;
        }

        if (!empty($data)) {
            $content[$shName]['data'] = $data;
            $content[$shName]['options']['freezePane'] = 'A2';
            $content[$shName]['options']['horizontalAlignment'] = ['B1:Z' => 'left'];
            $content[$shName]['options']['selectRange'] = 'A2';
        }
    }

    private function is_18(string $dob): bool
    {
        return date_diff(date_create($dob), date_create())->y > 17;
    }

}
