<?php

namespace App\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine;
use Exception;
use Throwable;

define("CurrentMY", "MY2021");

/**
 * Class DataWarehouse
 * @package App\Controller
 */
class DataWarehouse
{

    /**
     * @var Connection $conn
     */
    protected Connection $conn;

    /**
     * @const BIGINT
     */
    const int BIGINT = 9223372036854775807;

    /**
     * Name columns to convert to proper case when returned from database queries.
     */
    private const array NAME_COLUMNS = [
        'First_Name',
        'Last_Name',
        'First Name',
        'Last Name',
        'FirstName',
        'LastName',
    ];

    /**
     * Email columns to convert to lowercase when returned from database queries.
     */
    private const array EMAIL_COLUMNS = [
        'Email',
        'email',
    ];

    /**
     * DataWarehouse constructor.
     * @param Connection $connection
     * @throws Exception
     */
    public function __construct(Connection $connection)
    {
        $this->conn = $connection;
    }

    /**
     * @return int
     */
    public function bigLimit(): int
    {
        return self::BIGINT;
    }

    /**
     * @param $elem
     * @return null|object
     */
    private function getZero($elem): ?object
    {
        return isset($elem[0]) ? (object)$elem[0] : null;
    }

    /**
     * Convert First_Name / Last_Name fields (and variants) to proper case, email fields to lowercase,
     * and mark LiveScan_Date / SafeSport_Date as "Not Required - Youth" for anyone under 18 using DOB.
     *
     * @param array[] $rows
     * @return array[]
     */
    private function properCaseNames(array $rows): array
    {
        $today = new DateTimeImmutable('today');

        foreach ($rows as &$row) {
            foreach (self::NAME_COLUMNS as $col) {
                if (isset($row[$col]) && is_string($row[$col])) {
                    $row[$col] = ucwords(strtolower($row[$col]), " -'");
                }
            }
            foreach (self::EMAIL_COLUMNS as $col) {
                if (isset($row[$col]) && is_string($row[$col])) {
                    $row[$col] = strtolower($row[$col]);
                }
            }
            if (!empty($row['DOB']) && is_string($row['DOB'])) {
                $dob = date_create($row['DOB']);
                if (false !== $dob && $dob->diff($today)->y < 18) {
                    if (array_key_exists('LiveScan_Date', $row)) {
                        $row['LiveScan_Date'] = 'Not Required - Youth';
                    }
                    if (array_key_exists('SafeSport_Date', $row)) {
                        $row['SafeSport_Date'] = 'Not Required - Youth';
                    }
                }
            }
        }
        unset($row);

        return $rows;
    }

    //User fetchAllAssociative functions

    /**
     * @return array
     * @throws Doctrine\DBAL\Exception
     */
    public function getAllUsers(): array
    {

        return $this->conn->fetchAllAssociative('SELECT * FROM crs_users');
    }

    /**
     * @param $name
     * @return null|object
     * @throws Doctrine\DBAL\Exception
     */
    public function getUserByName($name): ?object
    {
        if (empty($name)) {
            return null;
        }

        $user = $this->conn->fetchAllAssociative("SELECT * FROM crs_users WHERE `name` LIKE '$name'");

        return $this->getZero($user);

    }

    /**
     * @param $hash
     * @return null|object
     * @throws Doctrine\DBAL\Exception
     */
    public function getUserByHash($hash): ?object
    {
        if (empty($hash)) {
            return null;
        }

        $stmt = $this->conn->prepare("SELECT * FROM crs_users WHERE `hash` LIKE ?");
        $user = $stmt->executeQuery([$hash])->fetchAllAssociative();

        return $this->getZero($user);

    }

    /**
     * @param $user
     * @return null
     * @throws Doctrine\DBAL\Exception
     */
    public function setUser($user): null
    {
        if (empty($user['name'])) {
            return null;
        }

        $u = $this->getUserByName($user['name']);
        if (empty($u)) {
            $newUser = (object)array(
                'name' => $user['name'],
                'enabled' => $user['enabled'],
                'hash' => $user['hash'],
            );

            $stmt = $this->conn->prepare("INSERT INTO crs_users (`name`, `enabled`, `hash`) VALUES (?, ?, ?)");
            $stmt->executeQuery([$newUser->name, $newUser->enabled, $newUser->hash]);
            $newUser = $this->getUserByName($newUser->name);

            return $newUser?->id;

        } else {
            $stmt = $this->conn->prepare("UPDATE crs_users SET `hash` = ? WHERE `id` = ?");
            $stmt->executeQuery([$user['hash'], (int)$u->id]);

            return $u->id;
        }
    }

    /**
     * @param $user
     * @return null
     * @throws Doctrine\DBAL\Exception
     */
    public function removeUser($user): null
    {
        if (empty($user)) {
            return null;
        }
        $stmt = $this->conn->prepare("DELETE FROM crs_users WHERE `name` = ?");
        $stmt->executeQuery([$user->name]);

        return null;
    }

    /**
     * Fetch a single user row by numeric ID.
     *
     * @throws Doctrine\DBAL\Exception
     */
    public function getUserById(int $id): ?object
    {
        $rows = $this->conn->fetchAllAssociative(
            'SELECT `id`, `name`, `enabled`, `admin`, `section`, `area` FROM crs_users WHERE `id` = ?',
            [$id]
        );

        return $this->getZero($rows);
    }

    /**
     * Create a new user in crs_users with a bcrypt-hashed password.
     *
     * @throws Doctrine\DBAL\Exception
     */
    public function createUser(string $name, string $password, int $enabled, int $admin, string $section, string $area): void
    {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $this->conn->executeStatement(
            'INSERT INTO crs_users (`name`, `hash`, `enabled`, `admin`, `section`, `area`) VALUES (?, ?, ?, ?, ?, ?)',
            [$name, $hash, $enabled, $admin, $section, $area]
        );
    }

    /**
     * Modify an existing user in crs_users. Password hash is only updated when a non-empty password is supplied.
     *
     * @throws Doctrine\DBAL\Exception
     */
    public function updateUser(int $id, string $name, ?string $password, int $enabled, int $admin, string $section, string $area): void
    {
        if (null !== $password && '' !== $password) {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $this->conn->executeStatement(
                'UPDATE crs_users SET `name` = ?, `hash` = ?, `enabled` = ?, `admin` = ?, `section` = ?, `area` = ? WHERE `id` = ?',
                [$name, $hash, $enabled, $admin, $section, $area, $id]
            );
        } else {
            $this->conn->executeStatement(
                'UPDATE crs_users SET `name` = ?, `enabled` = ?, `admin` = ?, `section` = ?, `area` = ? WHERE `id` = ?',
                [$name, $enabled, $admin, $section, $area, $id]
            );
        }
    }

    /**
     * Delete a user from crs_users by numeric ID.
     *
     * @throws Doctrine\DBAL\Exception
     */
    public function deleteUserById(int $id): void
    {
        $this->conn->executeStatement('DELETE FROM crs_users WHERE `id` = ?', [$id]);
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefAssessors(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT * FROM crs_rpt_ra
            WHERE `sar` LIKE '%$userKey%' AND `MY` >= '$MY'
            ORDER BY `Section`, `Area`, ABS(`Region`), FIELD(`CertificationDesc`, 'National Referee Assessor', 'Referee Assessor', '') , `Last_Name` , `First_Name`
            LIMIT $limit
        "
        ));
    }

    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefNationalAssessors(): array
    {
        $MY = CurrentMY;

        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ra
            WHERE `CertificationDesc` = 'National Referee Assessor' AND `MY` >= '$MY'
            ORDER BY `Section`, `Area`, ABS(`Region`), `Last_Name` , `First_Name`
        "
        ));
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return mixed
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefInstructors(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ri
            WHERE `sar` LIKE '%$userKey%' AND `MY` >= '$MY'
            ORDER BY `Section`, `Area`, ABS(`Region`),
                     FIELD(`CertificationDesc`, 'National Referee Instructor', 'Advanced Referee Instructor',
                     'Intermediate Referee Instructor', 'Regional Referee Instructor', '') ,
                `Last_Name` , `First_Name` , `AdminID`
            LIMIT $limit
        "
        ));
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return mixed
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefInstructorEvaluators(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_rie
            WHERE `sar` LIKE '%$userKey%' AND `MY` >= '$MY'
            ORDER BY `Section`, `Area`, ABS(`Region`), FIELD
                (`InstructorDesc`, 'National Referee Instructor', 'Advanced Referee Instructor',
                'Intermediate Referee Instructor', 'Regional Referee Instructor', 'Referee Instructor') ,
                `Last_Name` , `First_Name`
            LIMIT $limit
        "
        ));
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return mixed
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefUpgradeCandidates(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_upgrades
            WHERE `sar` LIKE '%$userKey%' AND `MY` >= '$MY'
            ORDER BY LEFT(`SAR`,4), FIELD(`Training`, 'National Referee Course', 'Advanced Referee Course',
            'Intermediate Referee Course', 'National Referee Assessor Course', 'Referee Assessor Course',
            'Advanced Referee Instructor Course', 'Intermediate Referee Instructor Course',
            'Regional Referee Instructor Course', '') , `Last_Name` , `TrainingDate`
            LIMIT $limit
            "
        ));
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return mixed
     * @throws Doctrine\DBAL\Exception
     */
    public function getUnregisteredRefs(string $userKey = '', int $limit = self::BIGINT): array
    {
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_unregistered_refs
            WHERE `sar` LIKE '%$userKey%'
            ORDER BY `Section`, `Area`, ABS(`Region`),
                    FIELD(`CertificationDesc`, 'National Referee','National 2 Referee', 'Advanced Referee',
                    'Intermediate Referee', 'Regional Referee', 'Regional Referee & Safe Haven Referee',
                    'Assistant Referee', 'Assistant Referee & Safe Haven Referee', '8U Official',
                    '8U Official & Safe Haven Referee', '') , `Last Name` , `First Name` , `AYSOID`
            LIMIT $limit
            "
        ));
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getConcussionRefs(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        $results = $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE (`sar` LIKE '%$userKey%' ) AND
                  (`Concussion_Awareness_Date` = '') AND
                  `MY` >= '$MY'
            ORDER BY `Section` , `Area` , ABS(`Region`) , `Last_Name` , `First_Name` , `AdminID`
            LIMIT $limit
        "
        ));

        foreach ($results as &$result) {
            unset($result['Safe_Haven_Date']);
            unset($result['Sudden_Cardiac_Arrest_Date']);
            unset($result['SafeSport_Date']);
            unset($result['LiveScan_Date']);
            unset($result['Risk_Status']);
            unset($result['Risk_Expire_Date']);
        }

        return $results;
    }

    /**
     * @param string $userKey
     * @param integer $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getSafeHavenRefs(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE (`sar` LIKE '%$userKey%' ) AND
              (`Safe_Haven_Date` = '') AND
                  `MY` >= '$MY'
            ORDER BY `Section`, `Area` , ABS(`Region`) , `Last_Name` , `First_Name` , `AdminID`
            LIMIT $limit
        "
        ));
    }

    /**
     * @param mixed $userKey
     * @param integer $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getCompositeRefCerts(string $userKey = '', int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE `sar` LIKE '%$userKey%' AND `MY` >= '$MY'
            ORDER BY `Section`, `Area`, ABS(`Region`),
                FIELD(`CertificationDesc`, 'National Referee','National 2 Referee', 'Advanced Referee',
                'Intermediate Referee', 'Regional Referee', 'Regional Referee & Safe Haven Referee',
                'Assistant Referee', 'Assistant Referee & Safe Haven Referee', '8U Official',
                '8U Official & Safe Haven Referee', '') , `Last_Name` , `First_Name` , `AdminID`
            LIMIT $limit
            "
        ));
    }

    /**
     * Search the Composite Referee Certification & Training report by field or across all supported fields.
     *
     * @param string $userKey
     * @param string $field
     * @param string $query
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function searchCompositeRefCerts(
        string $userKey,
        string $field,
        string $query,
        int $limit = 250
    ): array {
        $query = trim($query);
        if ('' === $query) {
            return [];
        }

        $allowedFields = [
            'First_Name' => 'First_Name',
            'Last_Name' => 'Last_Name',
            'AdminID' => 'AdminID',
            'Email' => 'Email',
            'CertificationDesc' => 'CertificationDesc',
        ];

        $likeQuery = '%'.$query.'%';
        $likeUserKey = '%'.$userKey.'%';
        $MY = CurrentMY;
        $safeLimit = max(1, min($limit, 500));

        $params = [
            'userKey' => $likeUserKey,
            'my' => $MY,
        ];

        $buildFullNameClause = static function (string $input, array &$params): string {
            $normalized = trim((string) preg_replace('/[\s,&]+/', ' ', $input));
            $tokens = array_values(array_filter(explode(' ', $normalized), static fn (string $t): bool => '' !== $t));
            if (empty($tokens)) {
                return '1 = 0';
            }

            $parts = [];
            foreach ($tokens as $index => $token) {
                $paramName = 'nameTok'.$index;
                $params[$paramName] = '%'.mb_strtolower($token).'%';
                $parts[] = "(LOWER(`First_Name`) LIKE :$paramName OR LOWER(`Last_Name`) LIKE :$paramName)";
            }

            return '('.implode(' AND ', $parts).')';
        };

        $normalizedTokens = array_values(array_filter(
            explode(' ', trim((string) preg_replace('/[\s,&]+/', ' ', $query))),
            static fn (string $t): bool => '' !== $t
        ));
        $isMultiTokenName = in_array($field, ['First_Name', 'Last_Name'], true) && count($normalizedTokens) > 1;
        $likeQueryLower = '%'.mb_strtolower($query).'%';

        if ('Full_Name' === $field || $isMultiTokenName) {
            $searchClause = $buildFullNameClause($query, $params);
        } elseif (isset($allowedFields[$field])) {
            $column = $allowedFields[$field];
            $params['query'] = $likeQueryLower;
            $searchClause = "LOWER(`$column`) LIKE :query";
        } else {
            $params['query'] = $likeQueryLower;
            $fullNameClause = $buildFullNameClause($query, $params);
            $searchClause = "(LOWER(`First_Name`) LIKE :query
                OR LOWER(`Last_Name`) LIKE :query
                OR LOWER(`AdminID`) LIKE :query
                OR LOWER(`Email`) LIKE :query
                OR LOWER(`CertificationDesc`) LIKE :query
                OR $fullNameClause)";
        }

        $sql = "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE `sar` LIKE :userKey
                AND `MY` >= :my
                AND $searchClause
            ORDER BY `Section`, `Area`, ABS(`Region`),
                FIELD(`CertificationDesc`, 'National Referee','National 2 Referee', 'Advanced Referee',
                'Intermediate Referee', 'Regional Referee', 'Regional Referee & Safe Haven Referee',
                'Assistant Referee', 'Assistant Referee & Safe Haven Referee', '8U Official',
                '8U Official & Safe Haven Referee', ''), `Last_Name`, `First_Name`, `AdminID`
            LIMIT $safeLimit
        ";

        return $this->properCaseNames($this->conn->fetchAllAssociative($sql, $params));
    }

    /**
     * Search the Composite Referee Certification & Training report using criteria extracted from an uploaded CSV
     * (AdminID, First Name, Last Name, Email).
     *
     * @param string $userKey
     * @param array{adminIds?: string[], emails?: string[], namePairs?: array<int, array{0: string, 1: string}>, firstNames?: string[], lastNames?: string[]} $criteria
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function searchCompositeRefCertsByCsv(
        string $userKey,
        array $criteria,
        int $limit = 250
    ): array {
        $adminIds = array_values(array_unique(array_filter($criteria['adminIds'] ?? [], static fn (string $v): bool => '' !== $v)));
        $emails = array_values(array_unique(array_filter($criteria['emails'] ?? [], static fn (string $v): bool => '' !== $v)));
        $namePairs = $criteria['namePairs'] ?? [];
        $firstNames = array_values(array_unique(array_filter($criteria['firstNames'] ?? [], static fn (string $v): bool => '' !== $v)));
        $lastNames = array_values(array_unique(array_filter($criteria['lastNames'] ?? [], static fn (string $v): bool => '' !== $v)));

        $clauses = [];
        $params = [
            'userKey' => '%'.$userKey.'%',
            'my' => CurrentMY,
        ];

        if (!empty($adminIds)) {
            $placeholders = [];
            foreach ($adminIds as $i => $id) {
                $param = 'csvId'.$i;
                $params[$param] = mb_strtolower($id);
                $placeholders[] = ":$param";
            }
            $clauses[] = 'LOWER(`AdminID`) IN ('.implode(', ', $placeholders).')';
        }

        if (!empty($emails)) {
            $placeholders = [];
            foreach ($emails as $i => $email) {
                $param = 'csvEmail'.$i;
                $params[$param] = mb_strtolower($email);
                $placeholders[] = ":$param";
            }
            $clauses[] = 'LOWER(`Email`) IN ('.implode(', ', $placeholders).')';
        }

        foreach ($namePairs as $i => $pair) {
            $fnParam = 'csvFn'.$i;
            $lnParam = 'csvLn'.$i;
            $params[$fnParam] = mb_strtolower($pair[0]);
            $params[$lnParam] = mb_strtolower($pair[1]);
            $clauses[] = "(LOWER(`First_Name`) = :$fnParam AND LOWER(`Last_Name`) = :$lnParam)";
        }

        if (!empty($firstNames)) {
            $placeholders = [];
            foreach ($firstNames as $i => $fn) {
                $param = 'csvOnlyFn'.$i;
                $params[$param] = mb_strtolower($fn);
                $placeholders[] = ":$param";
            }
            $clauses[] = 'LOWER(`First_Name`) IN ('.implode(', ', $placeholders).')';
        }

        if (!empty($lastNames)) {
            $placeholders = [];
            foreach ($lastNames as $i => $ln) {
                $param = 'csvOnlyLn'.$i;
                $params[$param] = mb_strtolower($ln);
                $placeholders[] = ":$param";
            }
            $clauses[] = 'LOWER(`Last_Name`) IN ('.implode(', ', $placeholders).')';
        }

        if (empty($clauses)) {
            return [];
        }

        $safeLimit = max(1, min($limit, 500));
        $whereMatch = implode(' OR ', $clauses);

        $sql = "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE `sar` LIKE :userKey
                AND `MY` >= :my
                AND ($whereMatch)
            ORDER BY `Section`, `Area`, ABS(`Region`),
                FIELD(`CertificationDesc`, 'National Referee','National 2 Referee', 'Advanced Referee',
                'Intermediate Referee', 'Regional Referee', 'Regional Referee & Safe Haven Referee',
                'Assistant Referee', 'Assistant Referee & Safe Haven Referee', '8U Official',
                '8U Official & Safe Haven Referee', ''), `Last_Name`, `First_Name`, `AdminID`
            LIMIT $safeLimit
        ";

        return $this->properCaseNames($this->conn->fetchAllAssociative($sql, $params));
    }

    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getReports(): array
    {
        return $this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_reports
            WHERE `show` = 1
            ORDER BY `seq`
        "
        );
    }

    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getReportNotes(): array
    {
        return $this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_report_notes
            WHERE `enabled` IS TRUE
            ORDER BY `seq`
        "
        );
    }

    /**
     * @return mixed
     * @throws Doctrine\DBAL\Exception
     */
    public function getUpdateTimestamp(): mixed
    {
        $ts = $this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_lastUpdate
            ORDER BY `timestamp`
            LIMIT 1
            "
        );

        return $this->getZero($ts)->timestamp;
    }

//    public function getTableHeaders($tableName)
//    {
//        if (is_null($tableName)) {
//            return null;
//        }
//
//        $results = $this->conn::schema()->getColumnListing($tableName);
//
//        return $results;
//    }

//Log writer

    /**
     * @param $key
     * @param $msg
     * @return null
     * @throws Exception|Doctrine\DBAL\Exception
     */
    public function logInfo($key, $msg): null
    {
        $data = [
            'timestamp' => date('Y-m-d H:i:s'),
            'projectKey' => $key,
            'note' => $msg,
        ];

        $this->conn->insert('crs_log', $data);

        return null;
    }

    /**
     * @return array
     * @throws Doctrine\DBAL\Exception
     */
    public function getAccessLog(): array
    {
        return $this->conn->fetchAllAssociative("SELECT * FROM crs_log");
    }

    /**
     * @param mixed $userKey
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function SuddenCardiacArrestRefs(string $userKey, int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        $results = $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE (`sar` LIKE '%$userKey%' ) AND
                  (`Sudden_Cardiac_Arrest_Date` = '') AND
                  `MY` >= '$MY'
            ORDER BY `Section`, `Area` , ABS(`Region`) , `Last_Name` , `First_Name`
            LIMIT $limit
        "
        ));

        foreach ($results as &$result) {
            unset($result['Safe_Haven_Date']);
            unset($result['Concussion_Awareness_Date']);
            unset($result['SafeSport_Date']);
            unset($result['SafeSport_Expire_Date']);
            unset($result['LiveScan_Date']);
            unset($result['Risk_Status']);
            unset($result['Risk_Expire_Date']);
        }

        return $results;
    }

    /**
     * @param mixed $userKey
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getSafeSportRefs(string $userKey, int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        $results = $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE (`sar` LIKE '%$userKey%' ) AND `SafeSport_Date` <> '' AND `MY` >= '$MY'
            ORDER BY `Section`, `Area` , ABS(`Region`) , `Last_Name` , `First_Name`
            LIMIT $limit
        "
        ));

        foreach ($results as &$result) {
            unset($result['Safe_Haven_Date']);
            unset($result['Concussion_Awareness_Date']);
            unset($result['Sudden_Cardiac_Arrest_Date']);
            unset($result['LiveScan_Date']);
            unset($result['Risk_Status']);
            unset($result['Risk_Expire_Date']);
        }

        return $results;

    }

    /**
     * @param mixed $userKey
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getSafeSportExpirationRefs(string $userKey, int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        $results = $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_rssx
            WHERE (`sar` LIKE '%$userKey%' ) AND
                `MY` >= '$MY'
            ORDER BY `Section`, `Area`, ABS(`Region`), `Last_Name`, `First_Name`
            LIMIT $limit
        "
        ));

        foreach ($results as &$result) {
            unset($result['Cell_Phone']);
            unset($result['Gender']);
            unset($result['Safe_Haven_Date']);
            unset($result['Concussion_Awareness_Date']);
            unset($result['Sudden_Cardiac_Arrest_Date']);
            unset($result['LiveScan_Date']);
            unset($result['Risk_Status']);
            unset($result['Risk_Expire_Date']);
        }

        return $results;

    }

    /**
     * @param mixed $userKey
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getLiveScanRefs(string $userKey, int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        $results = $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE (`sar` LIKE '%$userKey%' ) AND
                  (`LiveScan_Date` = '') AND
                  `MY` >= '$MY'
            ORDER BY `Section`, `Area` , ABS(`Region`) , `Last_Name` , `First_Name`
            LIMIT $limit
        "
        ));

        foreach ($results as &$result) {
            unset($result['Safe_Haven_Date']);
            unset($result['Concussion_Awareness_Date']);
            unset($result['Sudden_Cardiac_Arrest_Date']);
            unset($result['SafeSport_Date']);
            unset($result['SafeSport_Expire_Date']);
            unset($result['Risk_Status']);
            unset($result['Risk_Expire_Date']);
        }

        return $results;

    }

    /**
     * @param mixed $userKey
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefsNewCerts(string $userKey, int $limit = self::BIGINT): array
    {
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
       SELECT DISTINCT
                `Section`, `Area`, `Region`, `First_Name` AS 'FirstName', `Last_Name` AS 'LastName', `Gender`, `Email`, `Address`, `City`, `State`, `PostalCode`, `CertificationDesc`, `CertificationDate`
            FROM
                `all.AdminInfo`
            WHERE (CONCAT(`Section`, '/', `Area`) LIKE '%$userKey%' )
                AND `CertificationDate` >= DATE_SUB(NOW(), INTERVAL 60 DAY)
                AND `CertificationDesc` IN ('National Referee', 'Advanced Referee', 'Intermediate Referee')
            ORDER BY CAST(`Section` AS UNSIGNED), `Area`, `Region`, FIELD(`CertificationDesc`,'National Referee' , 'Advanced Referee', 'Intermediate Referee'), `LastName`
            LIMIT $limit
            "
        ));

    }

    /**
     * @param mixed $userKey
     * @param int $limit
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getExpiredRiskRefs(string $userKey, int $limit = self::BIGINT): array
    {
        $MY = CurrentMY;

        $results = $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT *
            FROM crs_rpt_ref_certs
            WHERE (`sar` LIKE '%$userKey%' ) AND `Risk_Status` IN ('None', 'Expired', NULL) AND `MY` >= '$MY'
            ORDER BY `Section`, `Area` , ABS(`Region`) , `Last_Name` , `First_Name`
            LIMIT $limit
        "
        ));

        foreach ($results as &$result) {
            unset($result['Cell_Phone']);
            unset($result['Gender']);
            unset($result['Safe_Haven_Date']);
            unset($result['Concussion_Awareness_Date']);
            unset($result['Sudden_Cardiac_Arrest_Date']);
            unset($result['SafeSport_Date']);
            unset($result['SafeSport_Expire_Date']);
            unset($result['LiveScan_Date']);
        }

        return $results;

    }

    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefAssessorsReport(): array
    {
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT `SAR`,`CertificationDesc`,`First_Name`,`Last_Name`,`City`,`State`,`Email`
            FROM crs_rpt_ra
            WHERE `Current` <> ''
            ORDER BY FIELD(`CertificationDesc`, 'National Referee Assessor', 'Referee Assessor', ''),
                     `SAR`, `Last_Name` , `First_Name`
        "
        ));
    }

    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefInstructorsReport(): array
    {
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT `SAR`,`CertificationDesc`,`First_Name`,`Last_Name`,`City`,`State`,`Email`
            FROM crs_rpt_ri
            WHERE `Current` <> ''
            ORDER BY `Section`, `Area`, ABS(`Region`), FIELD(`CertificationDesc`, 'National Referee Instructor',
            'Advanced Referee Instructor', 'Intermediate Referee Instructor', 'Regional Referee Instructor'),
                `Last_Name` , `First_Name`
        "
        ));
    }

    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefInstructorEvaluatorsReport(): array
    {
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT `SAR`,`InstructorDesc`,`First_Name`,`Last_Name`,`City`,`State`,`Email`
            FROM crs_rpt_rie
            WHERE `InstructorDesc` IN ('National Referee Instructor', 'Advanced Referee Instructor') AND
                  `Current` <> ''
        "
        ));
    }


    /**
     * @return array[]
     * @throws Doctrine\DBAL\Exception
     */
    public function getRefNationalAssessorsReport(): array
    {
        return $this->properCaseNames($this->conn->fetchAllAssociative(
            "
            SELECT `SAR`,`CertificationDesc`,`First_Name`,`Last_Name`,`City`,`State`,`Email`
            FROM crs_rpt_ra
            WHERE `CertificationDesc` = 'National Referee Assessor' AND `Current` <> ''
            ORDER BY `Section`, `Area`, ABS(`Region`), `Last_Name` , `First_Name`
        "
        ));
    }

    /**
     * Batch-fetch additional Instructor, Instructor Evaluator, and Assessor certifications
     * from crs_rpt_ri, crs_rpt_rie, and crs_rpt_ra for the given search result rows.
     *
     * @param array[] $rows
     * @return array<string, array<int, array{label: string, value: string}>>
     */
    public function getVolunteerExtraCertifications(array $rows): array
    {
        if (empty($rows)) {
            return [];
        }

        $adminIds = [];
        $nameKeys = [];
        $firstNames = [];
        $lastNames = [];

        foreach ($rows as $row) {
            $adminId = trim((string) ($row['AdminID'] ?? ''));
            if ('' !== $adminId) {
                $adminIds[$adminId] = $adminId;
            }
            $first = mb_strtolower(trim((string) ($row['First_Name'] ?? '')));
            $last = mb_strtolower(trim((string) ($row['Last_Name'] ?? '')));
            if ('' !== $first && '' !== $last) {
                $nameKeys["$first|$last"] = true;
                $firstNames[$first] = $first;
                $lastNames[$last] = $last;
            }
        }

        $tables = [
            'crs_rpt_ri' => [
                'labelCol' => 'CertificationDesc',
                'defaultLabel' => 'Referee Instructor',
            ],
            'crs_rpt_rie' => [
                'labelCol' => 'InstructorDesc',
                'defaultLabel' => 'Referee Instructor Evaluator',
            ],
            'crs_rpt_ra' => [
                'labelCol' => 'CertificationDesc',
                'defaultLabel' => 'Referee Assessor',
            ],
        ];

        $dateCols = ['CertificationDate', 'Certification_Date', 'CertDate', 'Cert_Date', 'Date', 'AwardDate', 'TrainingDate'];
        $map = [];

        $addCert = static function (array &$bucket, string $label, string $value): void {
            if ('' === $label) {
                return;
            }
            if (!isset($bucket[$label]) || ('Certified' === $bucket[$label] && 'Certified' !== $value)) {
                $bucket[$label] = $value;
            }
        };

        $extractValue = static function (array $rec) use ($dateCols): string {
            foreach ($dateCols as $col) {
                if (isset($rec[$col]) && is_scalar($rec[$col])) {
                    $val = trim((string) $rec[$col]);
                    if ('' !== $val) {
                        return $val;
                    }
                }
            }
            foreach ($rec as $col => $raw) {
                if (is_scalar($raw) && preg_match('/date/i', (string) $col)) {
                    $val = trim((string) $raw);
                    if ('' !== $val) {
                        return $val;
                    }
                }
            }
            return 'Certified';
        };

        $MY = CurrentMY;

        foreach ($tables as $table => $cfg) {
            $fetched = [];

            // Prefer matching by AdminID when the table supports it
            if (!empty($adminIds)) {
                try {
                    $placeholders = implode(', ', array_fill(0, count($adminIds), '?'));
                    $sql = "SELECT * FROM `$table` WHERE `AdminID` IN ($placeholders) AND `MY` >= ?";
                    $fetched = $this->conn->fetchAllAssociative($sql, array_merge(array_values($adminIds), [$MY]));
                } catch (Throwable) {
                    $fetched = [];
                }
            }

            // Fall back to First_Name / Last_Name matching when AdminID isn't available or returned nothing
            if (empty($fetched) && !empty($firstNames) && !empty($lastNames)) {
                try {
                    $firstPlaceholders = implode(', ', array_fill(0, count($firstNames), '?'));
                    $lastPlaceholders = implode(', ', array_fill(0, count($lastNames), '?'));
                    $sql = "SELECT * FROM `$table`
                            WHERE LOWER(`First_Name`) IN ($firstPlaceholders)
                              AND LOWER(`Last_Name`) IN ($lastPlaceholders)
                              AND `MY` >= ?";
                    $fetched = $this->conn->fetchAllAssociative(
                        $sql,
                        array_merge(array_values($firstNames), array_values($lastNames), [$MY])
                    );
                } catch (Throwable) {
                    $fetched = [];
                }
            }

            foreach ($fetched as $rec) {
                $recAdminId = trim((string) ($rec['AdminID'] ?? ''));
                $recFirst = mb_strtolower(trim((string) ($rec['First_Name'] ?? '')));
                $recLast = mb_strtolower(trim((string) ($rec['Last_Name'] ?? '')));
                $recNameKey = ('' !== $recFirst && '' !== $recLast) ? "$recFirst|$recLast" : '';

                if ('' !== $recAdminId && isset($adminIds[$recAdminId])) {
                    $lookupKey = "id:$recAdminId";
                } elseif ('' !== $recNameKey && isset($nameKeys[$recNameKey])) {
                    $lookupKey = "name:$recNameKey";
                } else {
                    continue;
                }

                $label = trim((string) ($rec[$cfg['labelCol']] ?? ''));
                if ('' === $label) {
                    $label = $cfg['defaultLabel'];
                } elseif ('crs_rpt_rie' === $table && false === stripos($label, 'evaluator')) {
                    $label = 'Referee Instructor Evaluator ('.$label.')';
                }

                $value = $extractValue($rec);
                if (!isset($map[$lookupKey])) {
                    $map[$lookupKey] = [];
                }
                $addCert($map[$lookupKey], $label, $value);
            }
        }

        $result = [];
        foreach ($map as $key => $certs) {
            $items = [];
            foreach ($certs as $label => $value) {
                $items[] = ['label' => $label, 'value' => $value];
            }
            $result[$key] = $items;
        }

        return $result;
    }

}
