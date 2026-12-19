<?php

namespace Tests\Abstracts;

use App\Abstracts\AbstractController2;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class AbstractController2Test extends TestCase
{
    public function testSessionUsersCanBeLoaded(): void
    {
        global $kernel;
        $previousKernel = $kernel ?? null;
        $connection = $this->createMock(Connection::class);
        $kernel = new class($connection) {
            public function __construct(private Connection $connection) {}

            public function getContainer(): object
            {
                return new class($this->connection) {
                    public function __construct(private Connection $connection) {}

                    public function get(string $id): Connection
                    {
                        return $this->connection;
                    }
                };
            }
        };

        try {
            foreach ([null, (object) ['name' => 'User'], ['name' => 'User']] as $user) {
                $session = new Session(new MockArraySessionStorage());
                $session->set('user', $user);
                $request = new Request();
                $request->setSession($session);
                $stack = new RequestStack();
                $stack->push($request);
                $controller = new class($stack) extends AbstractController2 {
                    public function user(): array|\stdClass|null
                    {
                        return $this->user;
                    }
                };

                self::assertSame($user, $controller->user());
            }
        } finally {
            $kernel = $previousKernel;
        }
    }
}