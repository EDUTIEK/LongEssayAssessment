<?php

namespace ILIAS\Plugin\LongEssayAssessment\Assessment\Data;

use Edutiek\AssessmentService\Assessment\Data\WritingTask;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\RepositoryInterface;

class WritingTaskRepo implements \Edutiek\AssessmentService\Assessment\Data\WritingTaskRepo
{
    public function __construct(private readonly RepositoryInterface $repo)
    {
    }

    public function new(): WritingTask
    {
        return $this->repo->new();
    }

    public function one(int $id): ?WritingTask
    {
        return $this->repo->queryOneBy(['id' => $id]);
    }

    /**
     * @inheritDoc
     */
    public function allByWriterIdsAndAssId(array $writer_ids, int $ass_id): array
    {
        $query = "
            SELECT writing_task.*, writer.ass_id AS ass_id
            FROM xlas_as_writing_task AS writing_task
            JOIN xlas_as_writer AS writer ON writing_task.writer_id = writer.id
            WHERE "
            . $this->repo->where(['writer_id' => $writer_ids, 'ass_id' => $ass_id]);

        return $this->repo->queryAll($query);
    }

    public function all(): array
    {
        return $this->repo->all();
    }

    public function save(WritingTask $entity): void
    {
        $this->repo->replace($entity);
    }

    public function deleteByWriterId(int $writer_id): void
    {
        $this->repo->deleteAllBy(['writer_id' => $writer_id]);
    }

    public function deleteByAssId(int $ass_id): void
    {
        $query = "
            SELECT writing_task.id as id, writer.ass_id AS ass_id
            FROM xlas_as_writing_task AS writing_task
            JOIN xlas_as_writer AS writer ON writing_task.writer_id = writer.id
            WHERE "
            . $this->repo->where(['ass_id' => $ass_id]);

        $this->repo->deleteAllBy(['id' => array_map(fn($row) => $row['id'], $this->repo->queryAllRaw($query))]);
    }

    /**
     * @inheritDoc
     */
    public function allFileIds(): array
    {
        return array_merge(
            $this->repo->queryStrings("SELECT writing_file FROM " . $this->repo->table() . " WHERE writing_file IS NOT NULL", 'writing_file'),
            $this->repo->queryStrings("SELECT correction_file FROM " . $this->repo->table() . " WHERE correction_file IS NOT NULL", 'correction_file')
        );
    }
}