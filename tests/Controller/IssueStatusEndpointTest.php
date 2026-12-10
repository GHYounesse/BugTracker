<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Issue;
use App\Entity\IssueActivity;
use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * POST /issue/{id}/status: who may move an issue, and what happens when they do.
 * Runs against the *_test database (created with doctrine:schema:create --env=test).
 */
class IssueStatusEndpointTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Project $project;
    private Issue $issue;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $conn = $this->em->getConnection();
        foreach ($conn->createSchemaManager()->listTableNames() as $table) {
            $conn->executeStatement(sprintf('TRUNCATE TABLE %s RESTART IDENTITY CASCADE', $table));
        }

        $reporter = $this->makeUser('reporter');
        $category = (new Category())->setName('Bug');
        $this->em->persist($category);

        $this->project = (new Project())->setName('Board')->setKey('BRD')->setOwner($reporter)->setCreatedAt(new \DateTime());
        $this->em->persist($this->project);

        $this->issue = (new Issue())
            ->setProject($this->project)->setCategory($category)->setReporter($reporter)
            ->setVisibility('public')->setPriority('normal')->setSeverity('minor')
            ->setStatus('new')->setSummary('Broken button')->setDescription('It does not click.')
            ->setSubmittedAt(new \DateTime())->setUpdatedAt(new \DateTime());
        $this->em->persist($this->issue);
        $this->em->flush();
    }

    public function testAnonymousUserIsSentToLogin(): void
    {
        $this->client->request('POST', $this->url(), ['status' => 'closed']);

        $this->assertResponseRedirects('/login');
        $this->assertSame('new', $this->reload()->getStatus());
    }

    public function testManagerCanMoveAnIssueAndTheChangeIsLogged(): void
    {
        $this->login($this->makeMember('manager', ProjectMember::ROLE_MANAGER));

        $this->move('accepted');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['id' => $this->issue->getId(), 'status' => 'accepted', 'previousStatus' => 'new', 'changed' => true],
            $this->json()
        );
        $this->assertSame('accepted', $this->reload()->getStatus());
        $this->assertSame(1, $this->em->getRepository(IssueActivity::class)->count([]));
    }

    public function testMovingToTheSameStatusChangesNothing(): void
    {
        $this->login($this->makeMember('manager', ProjectMember::ROLE_MANAGER));

        $this->move('new');

        $this->assertResponseIsSuccessful();
        $this->assertFalse($this->json()['changed']);
        $this->assertSame(0, $this->em->getRepository(IssueActivity::class)->count([]));
    }

    public function testPlainMemberCannotMoveAnIssue(): void
    {
        $this->login($this->makeMember('member', ProjectMember::ROLE_MEMBER));

        $this->move('closed');

        $this->assertResponseStatusCodeSame(403);
        $this->assertSame('new', $this->reload()->getStatus());
    }

    public function testUserOutsideTheProjectGetsNotFoundNotForbidden(): void
    {
        $this->login($this->makeUser('outsider'));

        $this->move('closed');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('new', $this->reload()->getStatus());
    }

    public function testMissingIssueGetsTheSameAnswerAsAHiddenOne(): void
    {
        $this->login($this->makeUser('outsider'));

        $this->move('closed', 999999);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testManagerOfAnotherProjectCannotMoveThisIssue(): void
    {
        $other = (new Project())->setName('Other')->setKey('OTH')->setOwner($this->issue->getReporter())->setCreatedAt(new \DateTime());
        $this->em->persist($other);
        $user = $this->makeUser('othermanager');
        $this->em->persist((new ProjectMember())->setProject($other)->setUser($user)->setRole(ProjectMember::ROLE_MANAGER));
        $this->em->flush();
        $this->login($user);

        $this->move('closed');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('new', $this->reload()->getStatus());
    }

    public function testSiteAdminCanMoveAnyIssue(): void
    {
        $this->login($this->makeUser('admin', ['ROLE_ADMIN']));

        $this->move('processed');

        $this->assertResponseIsSuccessful();
        $this->assertSame('processed', $this->reload()->getStatus());
    }

    public function testMissingOrWrongTokenIsRejected(): void
    {
        $this->login($this->makeMember('manager', ProjectMember::ROLE_MANAGER));
        $this->client->request('GET', '/');

        $this->client->request('POST', $this->url(), ['status' => 'closed']);
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->url(), ['status' => 'closed'], [], ['HTTP_X_CSRF_TOKEN' => 'forged']);
        $this->assertResponseStatusCodeSame(403);

        $this->assertSame('new', $this->reload()->getStatus());
    }

    public function testUnknownStatusIsRejected(): void
    {
        $this->login($this->makeMember('manager', ProjectMember::ROLE_MANAGER));

        $this->move('banana');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('new', $this->reload()->getStatus());
    }

    public function testGetRequestsAreNotAllowed(): void
    {
        $this->login($this->makeMember('manager', ProjectMember::ROLE_MANAGER));

        $this->client->request('GET', $this->url());

        $this->assertResponseStatusCodeSame(405);
    }

    private function url(?int $id = null): string
    {
        return sprintf('/issue/%d/status', $id ?? $this->issue->getId());
    }

    /** Sends a move with the CSRF token the dashboard board hands to its script. */
    private function move(string $status, ?int $id = null): void
    {
        $crawler = $this->client->request('GET', '/');
        $token = $crawler->filter('.issue-board')->attr('data-csrf');

        $this->client->request(
            'POST',
            $this->url($id),
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token],
            json_encode(['status' => $status])
        );
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function reload(): Issue
    {
        $this->em->clear();

        return $this->em->getRepository(Issue::class)->find($this->issue->getId());
    }

    private function login(User $user): void
    {
        $this->client->loginUser($user);
    }

    private function makeMember(string $name, string $role): User
    {
        $user = $this->makeUser($name);
        $this->em->persist((new ProjectMember())->setProject($this->project)->setUser($user)->setRole($role));
        $this->em->flush();

        return $user;
    }

    /** @param string[] $roles */
    private function makeUser(string $name, array $roles = []): User
    {
        $user = (new User())->setUsername($name)->setRoles($roles)->setPassword('not-a-real-hash')->setEmail($name.'@example.test');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
