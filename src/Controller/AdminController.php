<?php

namespace App\Controller;

use App\Abstracts\AbstractController2;
use DateMalformedStringException;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

class AdminController extends AbstractController2
{
    private bool $super;

    /**
     * AdminController constructor.
     *
     * @throws \Exception
     */
    public function __construct(RequestStack $requestStack)
    {
        parent::__construct($requestStack);
    }

    /**
     *
     * @param Request $request
     * @return RedirectResponse|Response|null
     *
     * @throws Exception|DateMalformedStringException
     */
    #[Route("/admin", name: "admin" )]
    public function index(Request $request): RedirectResponse|Response|null
    {
        $sa = $this->session->get('superadmin');
        $this->super = is_bool($sa) ? $sa : false;

        if (!$this->isAuthorized() && !$this->super) {
            return $this->redirectToRoute('reports');
        }

        $this->logStamp($request);

        $request->query->set('user', (array) $this->user);
        $response = new Response();
        $response->headers->set('admin', $this->generateUrl('admin'));

        return match ($this->handler($request)) {
            'Done' => $this->redirectToRoute('reports'),
            'ExportLog' => $this->redirectToRoute('log'),
            default => $this->renderPage(),
        };

    }

    /**
     * Super Admin endpoint to create, modify, or delete rows in crs_users.
     *
     * @throws Exception
     */
    #[Route("/reports/manage-users", name: "admin_users_manage", methods: ["POST"])]
    public function manageUsers(Request $request): JsonResponse
    {
        if (!$this->isAuthorized() || !$this->isSuperAdmin()) {
            return new JsonResponse(['ok' => false, 'message' => 'Unauthorized.'], Response::HTTP_FORBIDDEN);
        }

        $action = (string) $request->request->get('action', '');
        $userId = (int) $request->request->get('user_id', 0);
        $name = trim((string) $request->request->get('name', ''));
        $password = (string) $request->request->get('password', '');
        $enabled = $request->request->getBoolean('enabled') ? 1 : 0;
        $admin = $request->request->getBoolean('admin') ? 1 : 0;
        $section = trim((string) $request->request->get('section', ''));
        $area = strtoupper(trim((string) $request->request->get('area', '')));

        if ('' !== $area && !preg_match('/^[A-Z]$/', $area)) {
            return new JsonResponse(['ok' => false, 'message' => 'Area must be a single letter (A–Z).'], Response::HTTP_BAD_REQUEST);
        }

        $fetchList = function (): array {
            $users = $this->getAllUsersAsArray();
            usort($users, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
            return $users;
        };

        try {
            if ('create' === $action) {
                if ('' === $name) {
                    return new JsonResponse(['ok' => false, 'message' => 'Username is required.'], Response::HTTP_BAD_REQUEST);
                }
                if ('' === $password) {
                    return new JsonResponse(['ok' => false, 'message' => 'Password is required when creating a user.'], Response::HTTP_BAD_REQUEST);
                }
                if (null !== $this->dw->getUserByName($name)) {
                    return new JsonResponse(['ok' => false, 'message' => "User \"$name\" already exists."], Response::HTTP_CONFLICT);
                }

                $this->dw->createUser($name, $password, $enabled, $admin, $section, $area);
                $this->dw->logInfo('CRS', ($this->user->name ?? 'Super Admin').": Created user $name");

                return new JsonResponse([
                    'ok' => true,
                    'message' => "User \"$name\" created.",
                    'users' => $fetchList(),
                ]);
            }

            if ('modify' === $action) {
                if ($userId <= 0) {
                    return new JsonResponse(['ok' => false, 'message' => 'Please select a user to modify.'], Response::HTTP_BAD_REQUEST);
                }
                $existing = $this->dw->getUserById($userId);
                if (null === $existing) {
                    return new JsonResponse(['ok' => false, 'message' => 'Selected user was not found.'], Response::HTTP_NOT_FOUND);
                }
                if ('' === $name) {
                    return new JsonResponse(['ok' => false, 'message' => 'Username is required.'], Response::HTTP_BAD_REQUEST);
                }

                $this->dw->updateUser($userId, $name, '' !== $password ? $password : null, $enabled, $admin, $section, $area);
                $this->dw->logInfo('CRS', ($this->user->name ?? 'Super Admin').": Updated user $name");

                return new JsonResponse([
                    'ok' => true,
                    'message' => "User \"$name\" updated.",
                    'users' => $fetchList(),
                    'selectedId' => $userId,
                ]);
            }

            if ('delete' === $action) {
                if ($userId <= 0) {
                    return new JsonResponse(['ok' => false, 'message' => 'Please select a user to delete.'], Response::HTTP_BAD_REQUEST);
                }
                $existing = $this->dw->getUserById($userId);
                if (null === $existing) {
                    return new JsonResponse(['ok' => false, 'message' => 'Selected user was not found.'], Response::HTTP_NOT_FOUND);
                }
                if ('Super Admin' === ($existing->name ?? '')) {
                    return new JsonResponse(['ok' => false, 'message' => 'The Super Admin account cannot be deleted.'], Response::HTTP_BAD_REQUEST);
                }

                $this->dw->deleteUserById($userId);
                $this->dw->logInfo('CRS', ($this->user->name ?? 'Super Admin').": Deleted user $existing->name");

                return new JsonResponse([
                    'ok' => true,
                    'message' => "User \"$existing->name\" deleted.",
                    'users' => $fetchList(),
                ]);
            }

            return new JsonResponse(['ok' => false, 'message' => 'Invalid action.'], Response::HTTP_BAD_REQUEST);
        } catch (Throwable $e) {
            return new JsonResponse(['ok' => false, 'message' => 'Database error: '.$e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * @throws Exception
     */
    public function handler(Request $request): ?string
    {
        $this->user = $request->query->all('user');
        $this->msg[] = '';

        $_POST = $request->request->all();
        foreach (array_keys($_POST) as $key) {
            switch ($key) {
                case 'btnAddUser':
                    return $this->btnAddUser($_POST);

                case 'btnUpdate':
                    return $this->btnUpdate($_POST);

                case 'btnExportLog':
                    return 'ExportLog';

                case 'btnLogItem':
                    if (!empty($_POST['logNote'])) {
                        $msg = $this->user['name'].' note: '.$_POST['logNote'];
                        $this->dw->logInfo('CRS', $msg);
                    }

                    return 'LogItem';

                case 'btnDone':
                    return 'Done';
            }
        }

        return null;
    }

    /**
     * @return null
     *
     * @throws Exception|DateMalformedStringException
     */
    public function renderPage(): null
    {
        $adminPath = $this->generateUrl('admin');

        $content = [
            'admin' => $this->user['admin'],
            'users' => $this->renderContent(),
            'action' => $adminPath,
            'messageAdd' => $this->msg['add'] ?? '',
            'messageStyleAdd' => $this->msgStyle['add'] ?? '',
            'messageUpdate' => $this->msg['update'] ?? '',
            'messageStyleUpdate' => $this->msgStyle['update'] ?? '',
        ];

        $content = array_merge($content, $this->getBaseContent());

        return $this->render('admin.html.twig', $content);
    }

    /**
     * @throws Exception
     */
    protected function renderContent(): array
    {
        $users = $this->dw->getAllUsers();

        $selectOptions = [];
        foreach ($users as $user) {
            $user = (object) $user;
            if ($this->super) {
                $selectOptions[] = "$user->name";
            }
        }

        return $selectOptions;
    }

    /**
     * @throws Exception
     */
    protected function btnAddUser(array $post): string
    {
        $userName = $post['userName'];
        $pw = $post['newPassword'];

        $this->msg['add'] = '';
        if (empty($pw)) {
            $this->msg['add'] .= '<br>Password may not be blank.';
            $this->msgStyle['add'] .= 'color:#FF0000';
        }

        if (empty($userName)) {
            $this->msg['add'] .= 'User name may not be blank.';
            $this->msgStyle['add'] .= 'color:#FF0000';
        }

        $userData = [
            'name' => $userName,
            'enabled' => true,
        ];

        $this->msg['add'] = null;
        $this->msgStyle['add'] = null;
        $user = $this->dw->getUserByName($userName);

        if (is_null($user)) {
            $userData['hash'] = password_hash($pw, PASSWORD_BCRYPT);

            $this->dw->setUser($userData);
            $this->dw->logInfo('CRS', $this->user['name'].': New user '.$userData['name'].' added');
            $this->msg['add'] = "$userName has been enabled.";
            $this->msgStyle['add'] = 'color:#000000';
        } else {
            $this->msg['add'] = 'User already exists. Update the password below.';
            $this->msgStyle['add'] = 'color:#FF0000';
        }

        return 'AddUser';
    }

    /**
     * @throws Exception
     */
    protected function btnUpdate(array $post): string
    {
        $userName = $post['selectAssignor'];
        $pw = $post['passwordInput'];

        if (!empty($pw)) {
            $user = $this->dw->getUserByName($userName);

            $userData = [
                'name' => $user->name,
                'enabled' => $user->enabled,
            ];

            $userData['hash'] = password_hash($pw, PASSWORD_BCRYPT);

            $this->dw->setUser($userData);

            $this->msg['update'] = "$userName password has been updated.";
            $this->dw->logInfo('CRS', $this->user['name'].': '.$this->msg['update']);

            $this->msgStyle['update'] = 'color:#000000';
        } else {
            $this->msg['update'] = 'Password may not be blank.';
            $this->msgStyle['update'] = 'color:#FF0000';
        }

        return 'Update';
    }
}
