<?php

declare(strict_types=1);

namespace ILIAS\Plugin\LongEssayAssessment\Assessment\Data;

use ilDBInterface;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Generate;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\RepositoryFactory as FactoryTrait;
use ilAccessHandler;
use ilObjectDataCache;
use ilObjectFactory;
use ilTree;
use ILIAS\StaticURL\Builder\URIBuilder;

class RepositoryFactory implements \Edutiek\AssessmentService\Assessment\Data\Repositories
{
    use FactoryTrait;

    public function __construct(
        Generate $g,
        ilDBInterface $db,
        private readonly object $access,
        private readonly ilTree $tree,
        private readonly ilObjectDataCache $data_cache,
        private readonly ilObjectFactory $object_factory,
        private readonly object $uri_builder
    ) {
        $this->g = $g;
        $this->db = $db;
    }

    public function alert(): AlertRepo
    {
        return $this->repo(AlertRepo::class, Alert::class);
    }

    public function location(): LocationRepo
    {
        return $this->repo(LocationRepo::class, Location::class);
    }

    public function logEntry(): LogEntryRepo
    {
        return $this->repo(LogEntryRepo::class, LogEntry::class);
    }

    public function permissions(): PermissionsRepo
    {
        return $this->instances[PermissionsRepo::class] ??= new PermissionsRepo(($this->access)());
    }

    public function properties(): PropertiesRepo
    {
        return $this->instances[PropertiesRepo::class] ??= new PropertiesRepo($this->data_cache, $this->object_factory);
    }

    public function contextInfo(): ContextInfoRepo
    {
        return $this->instances[ContextInfoRepo::class] ??= new ContextInfoRepo($this->tree, ($this->access)(), ($this->uri_builder)());
    }

    public function correctionSettings(): CorrectionSettingsRepo
    {
        return $this->repo(CorrectionSettingsRepo::class, CorrectionSettings::class);
    }

    public function corrector(): CorrectorRepo
    {
        return $this->repo(CorrectorRepo::class, Corrector::class);
    }

    public function exportFile(): ExportFileRepo
    {
        return $this->repo(ExportFileRepo::class, ExportFile::class);
    }

    public function exportSettings(): ExportSettingsRepo
    {
        return $this->repo(ExportSettingsRepo::class, ExportSettings::class);
    }

    public function gradeLevel(): GradeLevelRepo
    {
        return $this->repo(GradeLevelRepo::class, GradeLevel::class);
    }

    public function orgaSettings(): OrgaSettingsRepo
    {
        return $this->repo(OrgaSettingsRepo::class, OrgaSettings::class);
    }

    public function pdfConfig(): PdfConfigRepo
    {
        return $this->repo(PdfConfigRepo::class, PdfConfig::class);
    }

    public function pdfSettings(): PdfSettingsRepo
    {
        return $this->repo(PdfSettingsRepo::class, PdfSettings::class);
    }

    public function writer(): WriterRepo
    {
        return $this->repo(WriterRepo::class, Writer::class);
    }

    public function writerClient(): WriterClientRepo
    {
        return $this->repo(WriterClientRepo::class, WriterClient::class);
    }

    public function disabledGroup(): DisabledGroupRepo
    {
        return $this->repo(DisabledGroupRepo::class, DisabledGroup::class);
    }

    public function notificationSettings(): NotificationSettingsRepo
    {
        return $this->repo(NotificationSettingsRepo::class, NotificationSettings::class);
    }

    public function notificationUser(): NotificationUserRepo
    {
        return $this->repo(NotificationUserRepo::class, NotificationUser::class);
    }

    public function notificationQueue(): NotificationQueueRepo
    {
        return $this->repo(NotificationQueueRepo::class, NotificationQueue::class);
    }

    public function writingTask(): WritingTaskRepo
    {
        return $this->repo(WritingTaskRepo::class, WritingTask::class);
    }
}
