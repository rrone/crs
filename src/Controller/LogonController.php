<?php

namespace App\Controller;

use App\Abstracts\AbstractController2;
use Exception;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LogonController extends AbstractController2
{
    private string $url;

    /**
     * LogonController constructor.
     *
     * @throws Exception
     */
    public function __construct(RequestStack $requestStack)
    {
        parent::__construct($requestStack);
    }

    /**
     *
     * @return RedirectResponse|Response
     *
     * @throws Exception
     */
#[Route('/', name: 'logon')]
#[Route("/logon", name: "/")]
    public function index(): RedirectResponse|Response
{
        $this->request->query->set('url', $this->generateUrl('logon'));

        $this->invoke($this->request);

        if ($this->isAuthorized()) {
            $this->logStamp($this->request);

            return $this->redirectToRoute('reports');
        }

        return $this->render('logon.html.twig', $this->renderPage());
    }

    public function invoke(Request $request): null
    {
        $this->url = $request->query->get('url');

        if ($request->isMethod('post')) {
            $userName = $request->request->get('user');
            $pass = $request->request->get('passwd');

            $user = $this->dw->getUserByName($userName);
            $this->user = $user;
            $session = $this->request->getSession();
            $session->set('user', $user);
            $session->set('superadmin', false);

            // try user pass
            $hash = $user?->hash;
            $authed = password_verify($pass, $hash);

            if ($authed) {
                $session->set('authed', true);
                $this->msg[0] = '';
            } else {
                // try master password
                $user = $this->dw->getUserByName('Super Admin');
                $hash = $user?->hash;
                $authed = password_verify($pass, $hash);

                if ($authed) {
                    $session->set('authed', true);
                    $session->set('admin', true);
                    $session->set('superadmin', true);
                    $this->msg[0] = '';
                } else {
                    $session->set('authed', false);
                    $session->set('admin', false);
                    $this->msg[0] = 'Unrecognized password for '.$userName;
                }
            }
        }

        return null;
    }

    public function renderPage(): array
    {
        $content = [
            'content' => $this->renderContent(),
            'users' => $this->url,
            'message' => $this->msg[0],
            'admin' => $this->user->admin ?? false,
        ];

        return array_merge($content, $this->getBaseContent());
    }

    protected function renderContent(): ?string
    {
        $html = null;

        $users = $this->dw->getAllUsers();
        $logonPath = $this->generateUrl('logon');

        if (!is_null($users) > 0) {
            $html .= <<<EOD
                      <form name="form1" method="post" action="$logonPath">
        <div class="center">
			<table>
				<tr>
					<td style="width: 50%"><div class="right">Username:&nbsp;&nbsp;</div></td>
					<td style="width: 50%"><select id="user" class="form-control left-margin" name="user">
EOD;

            $html .= $this->selectedUsers($users);

            $html .= <<<EOD
                			            </select></td>
				</tr>

				<tr>
					<td style="width: 50%"><div class="right">Password:&nbsp;&nbsp;</div></td>
					<td>
						<div class="input-group">
							<input id="login-password" class="form-control" type="password" name="passwd">
							<div class="input-group-append">
								<button type="button"
										id="login-toggle-password"
										class="btn btn-outline-secondary px-2"
										aria-label="Show password"
										title="Show password"
										style="display: flex; align-items: center; justify-content: center;">
									<svg id="login-eye-show" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
										<circle cx="12" cy="12" r="3"></circle>
									</svg>
									<svg id="login-eye-hide" class="d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
										<line x1="1" y1="1" x2="23" y2="23"></line>
									</svg>
								</button>
							</div>
						</div>
					</td>
				</tr>
			</table>
			<p>
            <input type="submit" class="btn btn-primary btn-xs active" name="Submit" value="Logon">
			</p>
        </div>
      </form>
EOD;
        }

        return $html;
    }

    public function selectedUsers($users): ?string
    {
        $options = null;

        foreach ($users as $user) {
            $user = (object) $user;
            if ($user->enabled) {
                $options .= "<option>$user->name</option>\n";
            }
        }

        return $options;
    }
}
