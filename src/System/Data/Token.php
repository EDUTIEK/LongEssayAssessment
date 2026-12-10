<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

declare(strict_types=1);

namespace ILIAS\Plugin\LongEssayAssessment\System\Data;

use DateTimeInterface;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Attribute\Key;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Attribute\Sequence;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Attribute\Table;

#[Table(name: 'xlas_sy_token')]
class Token extends \Edutiek\AssessmentService\System\Data\Token
{
    #[Key]
    #[Sequence]
    private int $id = 0;
    private int $user_id = 0;
    private string $token = '';
    private ?DateTimeInterface $valid_until = null;

    public function getId(): int
    {
        return $this->id;
    }
    public function setId(int $id): static
    {
        $this->id = $id;
        return $this;
    }
    public function getUserId(): int
    {
        return $this->user_id;
    }
    public function setUserId(int $user_id): static
    {
        $this->user_id = $user_id;
        return $this;
    }
    public function getToken(): string
    {
        return $this->token;
    }
    public function setToken(string $token): static
    {
        $this->token = $token;
        return $this;
    }
    public function getValidUntil(): ?DateTimeInterface
    {
        return $this->valid_until;
    }
    public function setValidUntil(?DateTimeInterface $valid_until): static
    {
        $this->valid_until = $valid_until;
        return $this;
    }
}
