<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Un rangement : une étagère, une boîte ou une vitrine dans une pièce. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'location_room_name', columns: ['room', 'name'])]
class Location
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    public function __construct(
        #[ORM\Column(length: 60)]
        private string $room,
        #[ORM\Column(length: 60)]
        private string $name,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function rename(string $room, string $name): void
    {
        $this->room = $room;
        $this->name = $name;
    }

    /** @return array{id: string, room: string, name: string} */
    public function toArray(): array
    {
        return ['id' => (string) $this->id, 'room' => $this->room, 'name' => $this->name];
    }
}
