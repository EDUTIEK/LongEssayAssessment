<?php

namespace ILIAS\Plugin\LongEssayAssessment\Cron;

use ilLongEssayAssessmentPlugin;
use ilObjUser;
use ILIAS\Cron\CronJob;
use ILIAS\Cron\Job\Schedule\JobScheduleType;
use ILIAS\Cron\Job\JobResult;

class PrepareDocumentationFiles extends CronJob
{
    /** @see CronJobId::FILE_CLEANUP  */
    public const string id = 'xlas_documentation_files';
    public const int max_sub_jobs = 50;

    private ilLongEssayAssessmentPlugin $plugin;
    private ilObjUser $user;

    public function __construct()
    {
        global $DIC;
        $this->user = $DIC->user();
        $this->plugin = ilLongEssayAssessmentPlugin::getInstance();
    }

    public function getId(): string
    {
        return self::id;
    }

    public function getTitle(): string
    {
        return $this->plugin->txt('cron_documentation_files_title');
    }

    public function getDescription(): string
    {
        return $this->plugin->txt('cron_documentation_files_description');
    }

    public function hasAutoActivation(): bool
    {
        return false;
    }

    public function hasFlexibleSchedule(): bool
    {
        return true;
    }

    public function getDefaultScheduleType(): JobScheduleType
    {
        return JobScheduleType::IN_HOURS;
    }

    public function getDefaultScheduleValue(): ?int
    {
        return 1;
    }

    public function run(): JobResult
    {
        $result = $this->plugin->dic()->cron($this->user->getId())->prepareWritingTaskFilesHandler(self::max_sub_jobs)->run();

        if ($result->isOk()) {
            $cron_result = new JobResult();
            $cron_result->setStatus(JobResult::STATUS_OK);
            $cron_result->setMessage(implode(' | ', $result->notes()));
        } else {
            $cron_result = new JobResult();
            $cron_result->setStatus(JobResult::STATUS_FAIL);
            $cron_result->setMessage(implode(' | ', $result->failures()));
        }

        return $cron_result;
    }
}
