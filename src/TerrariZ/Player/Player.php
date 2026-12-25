<?php
namespace TerrariZ\Player;

use TerrariZ\Utils\Color;

class Player
{
    private ?int $id = null;
    private ?int $socketId = null;

    public int $uid;
    public string $username;
    public int $skinVariant;
    public int $hair;
    public int $hairDye;
    public bool $hideVisuals;
    public bool $hideVisuals2;
    public bool $hideMisc;
    public Color $hairColor;
    public Color $skinColor;
    public Color $eyeColor;
    public Color $shirtColor;
    public Color $undershirtColor;
    public Color $pantsColor;
    public Color $shoeColor;
    public int $difficultyFlag;
    public int $flags2;
    public int $flags3;

    private string $uuid = '';
    private int $currentMana = 0;
    private int $maxMana = 20;
    private int $currentHP = 100;
    private int $maxHP = 100;
    private bool $worldReceived = false;

    /** @var array<int, array{netId:int,stack:int,prefix:int}> */
    private array $inventory = [];

    private float $posX = 0.0;
    private float $posY = 0.0;
    private float $velX = 0.0;
    private float $velY = 0.0;
    private int $selectedItem = 0;
    private int $spawnContext = 0;

    /** @var array<int, int> */
    private array $zoneFlags = [0, 0, 0, 0];

    private int $tileX = 0;
    private int $tileY = 0;
    private bool $dead = false;

    public function __construct(
        int $uid,
        string $username,
        int $skinVariant,
        int $hair,
        int $hairDye,
        int $hideVisuals,
        int $hideVisuals2,
        int $hideMisc,
        Color $hairColor,
        Color $skinColor,
        Color $eyeColor,
        Color $shirtColor,
        Color $undershirtColor,
        Color $pantsColor,
        Color $shoeColor,
        int $difficultyFlag,
        int $flags2,
        int $flags3
    ) {
        $this->uid = $uid;
        $this->username = $username;
        $this->skinVariant = $skinVariant;
        $this->hair = $hair;
        $this->hairDye = $hairDye;
        $this->hideVisuals = $hideVisuals;
        $this->hideVisuals2 = $hideVisuals2;
        $this->hideMisc = $hideMisc;
        $this->hairColor = $hairColor;
        $this->skinColor = $skinColor;
        $this->eyeColor = $eyeColor;
        $this->shirtColor = $shirtColor;
        $this->undershirtColor = $undershirtColor;
        $this->pantsColor = $pantsColor;
        $this->shoeColor = $shoeColor;
        $this->difficultyFlag = $difficultyFlag;
        $this->flags2 = $flags2;
        $this->flags3 = $flags3;
    }

    public function setUUID(string $uuid): void
    {
        $this->uuid = $uuid;
    }

    public function getUUID(): string
    {
        return $this->uuid;
    }

    public static function fromPacketData(array $data): Player
    {
        return new Player(
            (int) $data['uid'],
            (string) $data['username'],
            (int) $data['skinVariant'],
            (int) $data['hair'],
            (int) $data['hairDye'],
            (int) $data['hideVisuals'],
            (int) $data['hideVisuals2'],
            (int) $data['hideMisc'],
            new Color($data['hairColorR'], $data['hairColorG'], $data['hairColorB']),
            new Color($data['skinColorR'], $data['skinColorG'], $data['skinColorB']),
            new Color($data['eyeColorR'], $data['eyeColorG'], $data['eyeColorB']),
            new Color($data['shirtColorR'], $data['shirtColorG'], $data['shirtColorB']),
            new Color($data['undershirtColorR'], $data['undershirtColorG'], $data['undershirtColorB']),
            new Color($data['pantsColorR'], $data['pantsColorG'], $data['pantsColorB']),
            new Color($data['shoeColorR'], $data['shoeColorG'], $data['shoeColorB']),
            (int) $data['difficultyFlag'],
            (int) $data['flags2'],
            (int) $data['flags3']
        );
    }

    public function setCurrentMana(int $mana): void { $this->currentMana = $mana; }
    public function setMaxMana(int $mana): void { $this->maxMana = $mana; }
    public function getCurrentMana(): int { return $this->currentMana; }
    public function getMaxMana(): int { return $this->maxMana; }

    public function setCurrentHP(int $hp): void { $this->currentHP = $hp; }
    public function setMaxHP(int $hp): void { $this->maxHP = $hp; }
    public function getCurrentHP(): int { return $this->currentHP; }
    public function getMaxHP(): int { return $this->maxHP; }

    public function getUID(): int { return $this->uid; }
    public function getUsername(): string { return $this->username; }

    public function setSocketId(int $socketId): void { $this->socketId = $socketId; }
    public function getSocketId(): ?int { return $this->socketId; }

    public function setId(int $id): void { $this->id = $id; }
    public function getId(): ?int { return $this->id; }

    public function setInventorySlot(int $slotId, int $netId, int $stack, int $prefix): void
    {
        $this->inventory[$slotId] = [
            'netId'  => $netId,
            'stack'  => $stack,
            'prefix' => $prefix,
        ];
    }

    public function getInventory(): array { return $this->inventory; }

    public function setPosition(float $posX, float $posY): void
    {
        $this->posX = $posX;
        $this->posY = $posY;
        $this->tileX = (int) floor($posX / 16.0);
        $this->tileY = (int) floor($posY / 16.0);
    }

    public function setTilePosition(int $tileX, int $tileY): void
    {
        $this->tileX = $tileX;
        $this->tileY = $tileY;
        $this->posX = (float) ($tileX * 16);
        $this->posY = (float) ($tileY * 16);
    }

    public function getPosX(): float { return $this->posX; }
    public function getPosY(): float { return $this->posY; }
    public function getTileX(): int { return $this->tileX; }
    public function getTileY(): int { return $this->tileY; }

    public function setVelocity(float $velX, float $velY): void
    {
        $this->velX = $velX;
        $this->velY = $velY;
    }

    public function getVelX(): float { return $this->velX; }
    public function getVelY(): float { return $this->velY; }

    public function setSelectedItem(int $slot): void { $this->selectedItem = $slot; }
    public function getSelectedItem(): int { return $this->selectedItem; }

    public function setSpawnContext(int $context): void { $this->spawnContext = $context; }
    public function getSpawnContext(): int { return $this->spawnContext; }

    /** @param array<int, int> $flags */
    public function setZoneFlags(array $flags): void
    {
        $this->zoneFlags = [
            (int) ($flags[0] ?? 0) & 0xFF,
            (int) ($flags[1] ?? 0) & 0xFF,
            (int) ($flags[2] ?? 0) & 0xFF,
            (int) ($flags[3] ?? 0) & 0xFF,
        ];
    }

    /** @return array<int, int> */
    public function getZoneFlags(): array { return $this->zoneFlags; }

    public function setDead(bool $dead): void { $this->dead = $dead; }
    public function isDead(): bool { return $this->dead; }

    public function hasReceivedWorld(): bool { return $this->worldReceived; }
    public function setReceivedWorld(bool $v): void { $this->worldReceived = $v; }
}
