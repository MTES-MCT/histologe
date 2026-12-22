<?php

namespace App\Tests\Functional\Repository\Behaviour;

use App\Entity\Model\SuiviMetaData;
use App\Entity\Suivi;
use App\Entity\User;
use App\Repository\Behaviour\SuiviAuthorAnonymizer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class SuiviAuthorAnonymizerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private SuiviAuthorAnonymizer $suiviAuthorAnonymizer;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        /** @var ManagerRegistry $doctrine */
        $doctrine = $kernel->getContainer()->get('doctrine');

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $doctrine->getManager();

        $this->entityManager = $entityManager;
        $this->suiviAuthorAnonymizer = new SuiviAuthorAnonymizer($entityManager);
    }

    public function testAnonymizeCreatedBy(): void
    {
        // compte archivé : les fixtures suffixent son email par « .archived@... »
        $user = $this->findUserByEmailPrefix('user-13-09@signal-logement.fr');
        $otherUser = $this->findUserByEmailPrefix('user-13-06@signal-logement.fr');

        /** @var array<int, Suivi> $suivis */
        $suivis = $this->entityManager->getRepository(Suivi::class)->findBy([], ['id' => 'ASC'], 3);
        [$suiviWithAuthor, $suiviWithoutAuthor, $suiviFromOtherUser] = $suivis;

        $suiviWithAuthor->setCreatedBy($user)->setMetaData(new SuiviMetaData(
            commentaireProcedureEngagee: 'Commentaire',
            createdByNomComplet: 'Jean DUPONT',
            createdByUserCategory: Suivi::CREATED_BY_USER_CATEGORY_AGENT,
            createdByUserEmail: 'jean.dupont@example.com',
        ));
        $suiviWithoutAuthor->setCreatedBy($user)->setMetaData(new SuiviMetaData(
            createdByUserCategory: Suivi::CREATED_BY_USER_CATEGORY_UNKNOWN,
        ));
        $suiviFromOtherUser->setCreatedBy($otherUser)->setMetaData(new SuiviMetaData(
            createdByNomComplet: 'Paul DURAND',
            createdByUserEmail: 'paul.durand@example.com',
        ));
        $this->entityManager->flush();

        $user->anonymize();
        $count = $this->suiviAuthorAnonymizer->anonymizeCreatedBy($user);

        $this->assertSame(1, $count);

        $metaData = $this->fetchMetaData($suiviWithAuthor);
        $this->assertSame('Utilisateur ANONYMISÉ', $metaData['created_by_nom_complet']);
        $this->assertSame($user->getEmail(), $metaData['created_by_user_email']);
        $this->assertStringStartsWith(User::ANONYMIZED_MAIL, $metaData['created_by_user_email']);
        $this->assertSame(Suivi::CREATED_BY_USER_CATEGORY_AGENT, $metaData['created_by_user_category']);
        $this->assertSame('Commentaire', $metaData['commentaire_procedure_engagee']);

        $metaData = $this->fetchMetaData($suiviWithoutAuthor);
        $this->assertNull($metaData['created_by_nom_complet']);
        $this->assertNull($metaData['created_by_user_email']);

        $metaData = $this->fetchMetaData($suiviFromOtherUser);
        $this->assertSame('Paul DURAND', $metaData['created_by_nom_complet']);
        $this->assertSame('paul.durand@example.com', $metaData['created_by_user_email']);
    }

    private function findUserByEmailPrefix(string $emailPrefix): User
    {
        return $this->entityManager->getRepository(User::class)->createQueryBuilder('u')
            ->where('u.email LIKE :email')
            ->setParameter('email', $emailPrefix.'%')
            ->getQuery()
            ->getSingleResult();
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchMetaData(Suivi $suivi): array
    {
        $metaData = $this->entityManager->getConnection()->fetchOne(
            'SELECT meta_data FROM suivi WHERE id = :id',
            ['id' => $suivi->getId()],
        );

        return json_decode((string) $metaData, true);
    }
}
