<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Photo;
use App\Lookup\CoverFetcher;
use App\Photo\PhotoException;
use App\Photo\PhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** TMDB interdit de garder ses contenus plus de 6 mois : ses affiches sont renouvelées à 5 mois, retirées à 6 (ADR 0004). */
#[AsCommand(name: 'app:covers:refresh', description: 'Renouvelle les affiches TMDB de plus de 5 mois.')]
final class RefreshCoversCommand extends Command
{
    private const int BATCH = 200;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoverFetcher $fetcher,
        private readonly PhotoStorage $storage,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<Photo> $photos */
        $photos = $this->em->getRepository(Photo::class)->createQueryBuilder('p')
            ->where('p.sourceUrl LIKE :tmdb AND p.fetchedAt < :limit')
            ->setParameter('tmdb', 'https://image.tmdb.org/%')->setParameter('limit', new \DateTimeImmutable('-5 months'))
            ->orderBy('p.fetchedAt')->setMaxResults(self::BATCH)->getQuery()->getResult();
        $expired = new \DateTimeImmutable('-175 days');
        $renewed = $removed = 0;
        foreach ($photos as $photo) {
            $bytes = $this->fetcher->fetch((string) $photo->getSourceUrl());
            try {
                if (null !== $bytes) {
                    $this->storage->write($photo->getId(), $this->storage->convert($bytes));
                    $photo->refreshed();
                    ++$renewed;

                    continue;
                }
            } catch (PhotoException) {
            }
            if ($photo->getFetchedAt() < $expired) {
                $this->em->remove($photo);
                $this->storage->delete($photo->getId());
                ++$removed;
            }
        }
        $this->em->flush();
        $output->writeln(\sprintf('Affiches TMDB : %d renouvelées, %d retirées.', $renewed, $removed));

        return Command::SUCCESS;
    }
}
