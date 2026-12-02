<?php

namespace ILIAS\Plugin\LongEssayAssessment\Assessment\Data;

use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Attribute\Key;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Attribute\Sequence;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Attribute\Table;

#[Table(name: 'xlas_as_writing_task')]
class WritingTask extends \Edutiek\AssessmentService\Assessment\Data\WritingTask
{
    #[Key]
    #[Sequence]
    private int $id = 0;
    private int $writer_id = 0;
    private int $task_id = 0;
    private ?string $writing_file = null;
    private ?string $correction_file = null;

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): WritingTask
    {
        $this->id = $id;
        return $this;
    }

    public function getWriterId(): int
    {
        return $this->writer_id;
    }

    public function setWriterId(int $writer_id): WritingTask
    {
        $this->writer_id = $writer_id;
        return $this;
    }

    public function getTaskId(): int
    {
        return $this->task_id;
    }

    public function setTaskId(int $task_id): WritingTask
    {
        $this->task_id = $task_id;
        return $this;
    }

    public function getWritingFile(): ?string
    {
        return $this->writing_file;
    }

    public function setWritingFile(?string $writing_file): WritingTask
    {
        $this->writing_file = $writing_file;
        return $this;
    }

    public function getCorrectionFile(): ?string
    {
        return $this->correction_file;
    }

    public function setCorrectionFile(?string $correction_file): WritingTask
    {
        $this->correction_file = $correction_file;
        return $this;
    }


}