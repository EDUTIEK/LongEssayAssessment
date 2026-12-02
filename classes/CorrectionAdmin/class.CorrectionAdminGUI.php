<?php

namespace ILIAS\Plugin\LongEssayAssessment\CorrectionAdmin;

use Edutiek\AssessmentService\Assessment\AssessmentGrading\ReadService as GradingService;
use Edutiek\AssessmentService\Assessment\Corrector\FullService as CorrectorService;
use Edutiek\AssessmentService\Assessment\Data\AssignFilter;
use Edutiek\AssessmentService\Assessment\Data\CombinedStatus;
use Edutiek\AssessmentService\Assessment\Data\CorrectionSettings;
use Edutiek\AssessmentService\Assessment\Data\ExportType;
use Edutiek\AssessmentService\Assessment\Data\Location;
use Edutiek\AssessmentService\Assessment\Data\OrgaSettings;
use Edutiek\AssessmentService\Assessment\Data\WritingTask;
use Edutiek\AssessmentService\Assessment\Writer\FullService as WriterService;
use Edutiek\AssessmentService\EssayTask\Essay\ClientService as EssayService;
use Edutiek\AssessmentService\System\Data\UserData;
use Edutiek\AssessmentService\System\User\ReadService as UserService;
use Edutiek\AssessmentService\Task\AssessmentStatus\FullService as AssessmentStatus;
use Edutiek\AssessmentService\Task\CorrectionProcess\FullService as CorrectionProcess;
use Edutiek\AssessmentService\Task\CorrectionProcess\ProcessStep;
use Edutiek\AssessmentService\Task\CorrectorAssignments\FullService as CorrectorAssignmentsService;
use Edutiek\AssessmentService\Task\CorrectorSummary\ReadService as SummaryService;
use ILIAS\Plugin\LongEssayAssessment\BaseGUI;
use ILIAS\Plugin\LongEssayAssessment\BaseObjectData;
use ILIAS\Plugin\LongEssayAssessment\GUI\Correction\CorrectionItem;
use ILIAS\Plugin\LongEssayAssessment\GUI\Correction\CorrectionTableParent;
use ILIAS\Plugin\LongEssayAssessment\Jump;
use ILIAS\Plugin\LongEssayAssessment\UI\Table\Action;
use ILIAS\Plugin\LongEssayAssessment\UI\Table\Helper\ConfirmationIds;
use ILIAS\UI\Component\Input\Input;
use ILIAS\UI\Component\Modal\RoundTrip;
use Edutiek\AssessmentService\System\Data\Result;
use ilSession;

use function ILIAS\UI\examples\Input\Field\Url\with_value;
use Edutiek\AssessmentService\Assessment\WritingTask\FullService as WritingTaskService;
use Edutiek\AssessmentService\Assessment\Data\WriterTaskKey;

/**
 * Correction Admin GUI class
 *
 * @ilCtrl_isCalledBy ILIAS\Plugin\LongEssayAssessment\CorrectionAdmin\CorrectionAdminGUI: ilObjLongEssayAssessmentGUI
 */
class CorrectionAdminGUI extends BaseGUI
{
    use ConfirmationIds;

    public const FILTER_YES = "1";
    public const FILTER_NO = "2";
    private OrgaSettings $settings;
    private WriterService $writer_service;
    private UserService $user_service;
    private ?array $location = null;
    private EssayService $essay_service;
    private AssessmentStatus $assessment_status;
    private SummaryService $summary_service;
    private CorrectorAssignmentsService $assignment_service;
    private CorrectorService $corrector_service;
    private GradingService $grading_service;
    private CorrectionSettings $correction_settings;
    private CorrectionProcess $correction_process;
    private WritingTaskService $writing_task_service;

    public function __construct(BaseObjectData $object)
    {
        parent::__construct($object);
        $this->writer_service = $this->assessment_api->writer();
        $this->user_service = $this->system_api->user();
        $this->essay_service = $this->essay_task_api->essay(true);
        $this->assessment_status = $this->task_api->assessmentStatus();
        $this->summary_service = $this->task_api->correctorSummary();
        $this->assignment_service = $this->task_api->correctorAssignments();
        $this->corrector_service = $this->assessment_api->corrector();
        $this->grading_service = $this->assessment_api->assessmentGrading();
        $this->correction_process = $this->task_api->correctionProcess();
        $this->writing_task_service = $this->assessment_api->writingTask();
    }

    private function exportTableAction(): Action\Export
    {
        return $this->plugin_ui_factory->table()->action()->export(
            "export",
            $this->plugin->txt('table_export'),
            $this->assessment_api->fileNameBuilder()->build(ExportType::CORRECTIONS, '')
        );
    }

    private function removeAuthorizationsAction(): Action\Form
    {
        $label = $this->correction_settings->getRequiredCorrectors() == 1
            ? $this->plugin->txt('remove_authorization')
            : $this->plugin->txt('remove_authorizations');
        return $this->plugin_ui_factory->table()->action()->form(
            "removeAuthorization",
            $label,
            $label,
            $this->removeAuthorizationsFields(...),
            $this->removeAuthorizations(...),
            $this->removeAuthorizationsEnabled(...),
            Action\Type::Standard,
        );
    }


    private function removeAuthorizationsEnabled(CorrectionItem $item): bool
    {
        foreach ([0, 1, 2] as $pos) {
            if ($item->getSummaryByPosition($pos)?->isAuthorized()) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param CorrectionItem[] $items
     * @return Input[]
     */
    private function removeAuthorizationsFields(array $items): array
    {
        $items = array_filter($items, fn(CorrectionItem $item) => $this->removeAuthorizationsEnabled($item));

        $keys = array_map(fn(CorrectionItem $item) =>
            new WriterTaskKey($item->getWriter()->getId(), $item->getTaskSettings()->getTaskId()), $items);

        $step = $this->ui_factory->input()->field()->radio(
            $this->plugin->txt('remove_correction_step'),
            $this->plugin->txt('remove_correction_step_info')
        );
        foreach ($this->correction_process->getRemovableStepsOptions($keys) as $value => $label) {
            $step = $step->withOption($value, $label);
            $step = $step->withValue($step->getValue() ?? $value);
        }

        $fields = [
            'info' => $this->getTableActionInfoField($items),
            'step' => $step,
            'reason' => $this->ui_factory->input()->field()->textarea(
                $this->plugin->txt('remove_correction_step_note'),
                $this->plugin->txt('remove_correction_step_note_info')
            )->withAdditionalTransformation($this->refinery->string()->hasMinLength(5))

        ];

        return $fields;
    }

    /**
     * @param CorrectionItem[] $items
     */
    private function removeAuthorizations(array $items, array $data)
    {
        $changed = [];
        $unchanged = [];

        foreach ($items as $item) {
            $writer = $this->writer_service->oneByWriterId($item->getWriter()->getId());
            $user = $this->user_service->getUser($writer->getUserId());
            $name = ($user?->getListname(false) ?? $this->plugin->txt('unknown')) . ' (' . $writer->getPseudonym() . ')'
                . ($this->object->getMultiTasks() ? ' - ' . $item->getTaskSettings()->getTitle() : '');

            $step = ProcessStep::tryFrom((int) $data['step']);
            if ($step === null) {
                $this->failure($this->plugin->txt('remove_correction_step_not_found'), true);
                $this->ctrl->redirect($this);
            }
            $reason = $data['reason'];

            $result = $this->correction_process->removeEqualOrHigherSteps(
                $item->getTaskSettings()->getTaskId(),
                $writer,
                $step,
                $reason
            );
            if ($result->isOk()) {
                $changed[] = $name;
            } else {
                $unchanged[] = $name . ': ' . implode(', ', $result->failures());
            }
        }

        $this->multiFeedback(
            $changed,
            $unchanged,
            $this->plugin->txt('remove_authorizations_done'),
            $this->plugin->txt('remove_authorizations_failed')
        );

        $this->ctrl->redirect($this);
    }

    private function changeCorrectorAction(): Action\Form
    {
        return $this->plugin_ui_factory->table()->action()->form(
            "change_corrector",
            $this->plugin->txt('change_corrector'),
            $this->lng->txt("submit"),
            $this->changeCorrectorFields(...),
            $this->changeCorrector(...),
            fn(CorrectionItem $item) => true,
            Action\Type::Standard
        )->withContent([
            $this->ui_factory->messageBox()->info($this->plugin->txt("change_corrector_info"))
        ])->withTransformations([$this, "changeCorrectorCheck"]);
    }

    /**
     * @param CorrectionItem[] $items
     */
    public function changeCorrectorCheck(array $items): array
    {
        $all_result = new Result();
        return [
            $this->refinery->custom()->constraint(
                function (array $data) use ($items, $all_result) {

                    $data['items'] = array_map(fn(CorrectionItem $item) => $item->getId(), $items);
                    $ignore_key = __METHOD__ . '.ignore_warnings_' . md5(serialize($data));
                    $ignore_warnings = (ilSession::get($ignore_key) ?? 0) > (time() - 30);
                    ilSession::set($ignore_key, '');

                    foreach ($items as $item) {
                        $result = $this->assignment_service->assignCorrectors(
                            $item->getTaskSettings()->getTaskId(),
                            $item->getWriter()->getId(),
                            $data["first_corrector"] ?? CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT,
                            $data["second_corrector"] ?? CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT,
                            $data["stitch_corrector"] ?? CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT,
                            true,
                            true
                        );
                        if (!empty($result->failures())) {
                            $all_result->addFailure($item->getWriterName() . ': ' . implode('; ', $result->failures()));
                        } elseif (!empty($result->notes())) {
                            $all_result->addNote($item->getWriterName() . ': ' . implode('; ', $result->notes()));
                        }
                    }
                    if (!empty($all_result->failures())) {
                        return false;
                    }
                    if (!empty($all_result->notes()) && !$ignore_warnings) {
                        ilSession::set($ignore_key, time());
                        return false;
                    }

                    return true;
                },
                function () use ($all_result) {
                    if (!empty($all_result->failures())) {
                        return $this->plugin->txt('change_corrector_check_failures')
                            . $this->renderer->render($this->ui_factory->listing()->unordered($all_result->failures()));
                    }
                    if (!empty($all_result->notes())) {
                        return $this->plugin->txt('change_corrector_check_warnings')
                            . $this->renderer->render($this->ui_factory->listing()->unordered($all_result->notes()));
                    }
                    return '';
                },
            )
        ];
    }

    /**
     * @param CorrectionItem[] $items
     */
    public function changeCorrectorFields(array $items): array
    {
        // Special entries for corrector selection
        $corrector_list = [
            CorrectorAssignmentsService::BLANK_CORRECTOR_ASSIGNMENT => $this->plugin->txt("corrector_assignments_empty"),
        ];
        if (count($items) > 1) {
            $corrector_list[CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT] = $this->plugin->txt("corrector_assignments_keep");
        }

        // Add available correctors to corrector selection
        $corrector_ids = [];
        foreach ($this->corrector_service->all() as $corrector) {
            $corrector_ids[$corrector->getId()] = $corrector->getUserId();
        }
        $names = array_map(fn(UserData $u) => $u->getListname(true), $this->user_service->getUsersByIds($corrector_ids));
        foreach ($corrector_ids as $id => $user_id) {
            if (isset($names[$user_id])) {
                $corrector_list[$id] = $names[$user_id];
            }
        }

        // Preset the assigned correctors
        $assigned = [];
        foreach ($items as $item) {
            $item_assigned = [
                0 => CorrectorAssignmentsService::BLANK_CORRECTOR_ASSIGNMENT,
                1 => CorrectorAssignmentsService::BLANK_CORRECTOR_ASSIGNMENT,
                2 => CorrectorAssignmentsService::BLANK_CORRECTOR_ASSIGNMENT,
            ];
            foreach ($this->assignment_service->allByTaskIdAndWriterId(
                $item->getTaskSettings()->getTaskId(),
                $item->getWriter()->getId()
            ) as $assignment) {
                $item_assigned[$assignment->getPosition()->value] = $assignment->getCorrectorId();
            }
            foreach ([0, 1, 2] as $pos) {
                if (!isset($assigned[$pos])) {
                    $assigned[$pos] = $item_assigned[$pos];
                } elseif ($assigned[$pos] !== $item_assigned[$pos]) {
                    $assigned[$pos] = CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT;
                }
            }
        }

        // Grading positions that can be assigned
        $positions = [
            0 => 'first_corrector'
        ];
        if ($this->correction_settings->getRequiredCorrectors() > 1) {
            $positions[1] = 'second_corrector';
        }
        if ($assigned[2] !== CorrectorAssignmentsService::BLANK_CORRECTOR_ASSIGNMENT
            || (count($items) == 1 && ($items[0]->getWriter()->getCombinedStatus() === CombinedStatus::STITCH_NEEDED))
        ) {
            $positions[2] = 'stitch_corrector';
        }

        // fields for the assignment selection
        foreach ($positions as $pos => $key) {
            $fields[$key] = $this->ui_factory->input()->field()->select(
                $this->correctorLabel($pos),
                $corrector_list,
                $this->plugin->txt('corrector_assignments_current') . ': ' . match($assigned[$pos]) {
                    CorrectorAssignmentsService::BLANK_CORRECTOR_ASSIGNMENT => $this->plugin->txt("corrector_assignments_empty"),
                    CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT => $this->plugin->txt("corrector_assignments_different"),
                    default => $corrector_list[$assigned[$pos]]
                }
            )->withRequired(true)
                ->withValue($assigned[$pos])
                ->withAdditionalTransformation($this->refinery->kindlyTo()->int());
        }

        return $fields;
    }

    private function correctorLabel(int $assignment_position)
    {
        return match($assignment_position) {
            0 => $this->correction_settings->getRequiredCorrectors() > 1
                    ? $this->plugin->txt("grading_pos_first")
                    : $this->plugin->txt("grading_pos_single"),
            1 => $this->plugin->txt("grading_pos_second"),
            2 => $this->plugin->txt("grading_pos_stitch"),
            default => sprintf($this->plugin->txt("grading_pos_x"), $assignment_position + 1)
        };
    }

    /**
     * @param CorrectionItem[] $items
     */
    public function changeCorrector(array $items, array $data)
    {
        $changed = [];
        $unchanged = [];

        foreach ($items as $item) {
            $user = $this->user_service->getUser($item->getWriter()->getUserId());
            $name = ($user?->getListname(false) ?? $this->plugin->txt('unknown')) . ' (' . $item->getWriter()->getPseudonym() . ')';

            $result = $this->assignment_service->assignCorrectors(
                $item->getTaskSettings()->getTaskId(),
                $item->getWriter()->getId(),
                $data["first_corrector"] ?? CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT,
                $data["second_corrector"] ?? CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT,
                $data["stitch_corrector"] ?? CorrectorAssignmentsService::UNCHANGED_CORRECTOR_ASSIGNMENT,
            );

            if ($result->isOk()) {
                $changed[] = $name;
            } else {
                $unchanged[] = $name . ': ' . implode(', ', $result->failures());
            }
        }

        $this->multiFeedback(
            $changed,
            $unchanged,
            $this->plugin->txt(count($changed) == 1 ? 'corrector_assignment_changed' : 'corrector_assignments_changed'),
            $this->plugin->txt('corrector_assignments_not_changed')
        );

        $this->ctrl->redirect($this, 'showItems');
    }

    private function mailToWriterOrCorrectorAction()
    {
        return $this->plugin_ui_factory->table()->action()->form(
            "mail_to_writer_or_corrector",
            $this->plugin->txt('mail_to_writer_or_corrector'),
            $this->plugin->txt('mail_to_writer_or_corrector'),
            $this->mailToWriterOrCorrectorFields(...),
            $this->mailToWriterOrCorrector(...),
            fn(CorrectionItem $item) => true,
            Action\Type::Standard
        );
    }

    /**
     * @param CorrectionItem[] $items
     */
    private function mailToWriterOrCorrectorFields(array $items): array
    {
        $fields = [
            'info' => $this->getTableActionInfoField($items),
            'writer' => $this->ui_factory->input()->field()->checkbox($this->plugin->txt('participant'))
        ];

        $num = array_reduce($items, fn(int $n, CorrectionItem $i) => $n = max($n, $i->getAssignedCorrectorsCount()), 0);

        if ($num > 0) {
            for ($i = 0; $i < $num; $i++) {
                $fields['corrector' . $i] = $this->ui_factory->input()->field()->checkbox(
                    $this->correctorLabel($i)
                );
            }
        }
        return $fields;
    }

    /**
     * @param CorrectionItem[] $items
     */
    public function mailToWriterOrCorrector(array $items, array $data)
    {
        $logins = [];
        foreach ($items as $item) {
            if ($data['writer'] ?? 0) {
                $logins[] = $item->getWriterLogin();
            }
            for ($p = 0; $p <= $item->getAssignedCorrectorsCount(); $p++) {
                $corrector = $item->getCorrectorDataByPosition($p);
                if ($corrector && $data['corrector' . $p] ?? 0) {
                    $logins[] = $corrector->getLogin();
                }
            }
        }

        $this->openMailForm(array_unique($logins), 'showItems');
    }

    private function downloadCorrectedPdfAction(): Action\Direct
    {
        return $this->plugin_ui_factory->table()->action()->direct(
            "download_corrected_pdf",
            $this->plugin->txt('download_corrected_pdf'),
            [$this, "downloadCorrectedPdf"],
            fn(CorrectionItem $item) => $item->canDownloadCorrectionPdf(),
            Action\Type::Standard
        );
    }

    /**
     * @param CorrectionItem[] $items
     */
    public function downloadCorrectedPdf(array $items)
    {
        $keys = array_map(fn(CorrectionItem $item) =>
            new WriterTaskKey($item->getWriter()->getId(), $item->getTaskSettings()->getTaskId()), $items);
        $writings = $this->writing_task_service->getByKeys($keys);

        $background = $this->assessment_api->export($this->object->getContextId())->downloadCorrections($writings, false, false);
        if ($background) {
            $this->info($this->plugin->txt('download_in_background_started'));
        }
    }

    private function downloadWrittenPdfAction(): Action\Direct
    {
        return $this->plugin_ui_factory->table()->action()->direct(
            "download_written_pdf",
            $this->plugin->txt('download_written_pdf'),
            [$this, "downloadWrittenPdf"],
            fn(CorrectionItem $item) => $item->getWriter()->canDownloadWrittenPdf(),
            Action\Type::Standard
        );
    }

    /**
     * @param CorrectionItem[] $items
     */
    public function downloadWrittenPdf(array $items)
    {
        $keys = array_map(fn(CorrectionItem $item) =>
            new WriterTaskKey($item->getWriter()->getId(), $item->getTaskSettings()->getTaskId()), $items);
        $writings = $this->writing_task_service->getByKeys($keys);

        $background = $this->assessment_api->export($this->object->getContextId())->downloadWritings($writings, false);
        if ($background) {
            $this->info($this->plugin->txt('download_in_background_started'));
        }
    }

    public function viewCorrection()
    {
        $this->assessment_api->appService()->openCorrector(
            $this->object->getContextId(),
            \ilObjLongEssayAssessmentGUI::_link($this->object->getRefId(), Jump::CORRECTOR_ADMIN, true),
            $this->get->integer('task_id'),
            $this->get->integer('writer_id'),
            true
        );
    }

    public function viewCorrectionLink(int $task_id, int $writer_id): string
    {
        $this->ctrl->setParameter($this, 'task_id', $task_id);
        $this->ctrl->setParameter($this, 'writer_id', $writer_id);
        return $this->ctrl->getLinkTarget($this, 'viewCorrection');
    }

    public function setUnsubmittedAsFinalizedAction()
    {
        return $this->plugin_ui_factory->table()->action()->confirmation(
            'finalize_unsubmitted',
            $this->plugin->txt('finalize_unsubmitted'),
            $this->plugin->txt('finalize_unsubmitted'),
            $this->plugin->txt('finalize_unsubmitted_confirmation'),
            $this->ctrl->getFormAction($this, "finalizeUnsubmitted"),
            fn(CorrectionItem $item) => $item->getWriterName()
                . ($this->object->getMultiTasks() ? ', ' . $item->getTaskSettings()->getTitle() : ''),
            fn(CorrectionItem $item) => $item->getWriter()->canFinalizedUnsubmitted(),
            Action\Type::Standard,
        );
    }

    private function finalizeUnsubmitted()
    {
        $essays = $this->essay_service->some($this->confirmationIds());
        $changed = [];
        $unchanged = [];



        foreach ($essays as $essay) {
            $writer = $this->writer_service->oneByWriterId($essay->getWriterId());
            $user = $this->user_service->getUser($writer->getUserId());
            $task = $this->task_api->manager()->one($essay->getTaskId());
            $name = ($user?->getListname(false) ?? $this->plugin->txt('unknown')) . ' (' . $writer->getPseudonym() . ')'
                . ($this->object->getMultiTasks() ? ' - ' . $task->getTitle() : '');

            $result = $this->writer_service->setUnsubmittedAsGraded($writer);
            if ($result) {
                $changed[] = $name;
            } else {
                $unchanged[] = $name;
            }
        }

        $this->multiFeedback(
            $changed,
            $unchanged,
            $this->plugin->txt('finalize_unsubmitted_done'),
            $this->plugin->txt('finalize_unsubmitted_failed')
        );

        $this->ctrl->redirect($this);
    }

    public function executeCommand()
    {
        $next_class = $this->ctrl->getNextClass();

        switch ($next_class) {
            default:
                $cmd = $this->ctrl->getCmd('showItems');
                switch ($cmd) {
                    case 'showItems':
                    case 'removeAuthorizations':
                    case 'mailToWriterOrCorrector':
                    case 'viewCorrection':
                    case 'correctorAssignmentAuto':
                    case 'correctorAssignmentSpreadsheetExportAll':
                    case 'correctorAssignmentSpreadsheetExportAuthorized':
                    case 'correctorAssignmentSpreadsheetImport':
                    case 'finalizeUnsubmitted':
                        $this->$cmd();
                        break;

                    default:
                        $this->tpl->setContent('unknown command: ' . $cmd);
                }
                break;
        }
    }
    public function showItems()
    {
        if (!empty($info = $this->assignment_service->getMissingAssignmentsInfo())) {
            $this->info($info, false);
        }

        $this->buildToolbar($this->toolbar);

        $location_avaiable = $this->hasLocations();
        $corrections = $this->getCorrectionSettings()->getRequiredCorrectors();
        if ($corrections > 1 && $this->getCorrectionSettings()->getStitchWhenDistance()) {
            $corrections++;
        }
        $multi = $this->getSettings()->getMultiTasks();
        $has_started = $this->getSettings()->getWritingStart() !== null ? $this->getSettings()->getWritingStart() < new \DateTimeImmutable() : true;

        $table_parent = new CorrectionTableParent(
            $this->dic,
            $this->plugin,
            [$this->object->getAssId()],
            $this->ctrl->getFormAction($this),
            $this->viewCorrectionLink(...)
        );
        $table_parent->setHasColumns(
            array_merge(
                ["image", "name", "login", "matriculation", "pseudonym", $location_avaiable ? "location" : null, "status", $multi ? "task" : null,
                         "writing_last_save", "word_count", "pdf_version", "result", "points", "grade", "finalized", "finalized_date", "finalized_name", "finalized_from_status"],
                ...array_map(fn($p) => ["corr_{$p}", "corr_{$p}_name", "corr_{$p}_status", "corr_{$p}_points", $multi ? "corr_{$p}_grade" : null, "corr_{$p}_authorized"], range(0, $corrections - 1)),
            )
        )->setInitialVisibleColumns(["name", "login", "pseudonym", "location", "status", $has_started ? "writing_last_save" : null, $has_started ? "word_count" : null, "corr_0", "corr_1", "corr_2", "result"])
         ->setHasFilterFields(["name", "corrector", $multi ? "task" : null, "location", "min_words", "max_words", "status", "assigned", "pdf_version"])
        ->setTableActions($this->getTableActions());

        $table = $this->plugin_ui_factory->table()->dataTable('correction_admin_table', $table_parent);
        $table->executeAction();

        $this->add($table)->show();
    }

    public function buildToolbar(\ilToolbarGUI $toolbar)
    {
        $toolbar->setFormAction($this->ctrl->getFormAction($this));

        $this->toolbar->addComponent($this->ui_factory->dropdown()->standard([
            $this->ui_factory->button()->shy(
                $this->plugin->txt('corrector_assignments_auto'),
                ''
            )->withOnClick($this->buildAutoAssignmentsModal()->getShowSignal()),
            $this->ui_factory->button()->shy(
                $this->plugin->txt("corrector_assignments_export_all"),
                $this->ctrl->getLinkTarget($this, "correctorAssignmentSpreadsheetExportAll")
            ),
            $this->ui_factory->button()->shy(
                $this->plugin->txt("corrector_assignments_export_authorized"),
                $this->ctrl->getLinkTarget($this, "correctorAssignmentSpreadsheetExportAuthorized")
            ),
            $this->ui_factory->button()->shy(
                $this->plugin->txt("corrector_assignments_import_action"),
                $this->ctrl->getLinkTarget($this, "correctorAssignmentSpreadsheetImport")
            )
        ])->withLabel($this->plugin->txt('corrector_assignments_dropdown')));

        $this->toolbar->addSeparator();
    }

    private function buildAutoAssignmentsModal(): RoundTrip
    {
        $fields = [];

        if ($this->getSettings()->getMultiTasks()) {
            $options = [0 => $this->plugin->txt("corrector_assignments_auto_all_tasks")];
            foreach ($this->task_api->manager()->all() as $task_info) {
                $options[$task_info->getId()] = $task_info->getTitle();
            }
            $fields['task'] = $this->ui_factory->input()->field()->select(
                $this->plugin->txt('task'),
                $options
            )
                ->withRequired(true)
                ->withValue(0);
        }

        $fields['filter'] = $this->ui_factory->input()->field()->radio(
            $this->plugin->txt('corrector_assignments_auto_filter')
        )
            ->withOption(AssignFilter::ALL->value, $this->plugin->txt('corrector_assignments_auto_filter_all'))
            ->withOption(AssignFilter::CORRECTABLE->value, $this->plugin->txt('corrector_assignments_auto_filter_correctable'))
            ->withValue(AssignFilter::ALL->value);

        $modal = $this->ui_factory->modal()->roundtrip(
            $this->plugin->txt('corrector_assignments_auto_title'),
            [],
            $fields,
            $this->ctrl->getFormAction($this, 'correctorAssignmentAuto')
        )
            ->withSubmitLabel($this->plugin->txt('corrector_assignments_auto_assign'));

        $this->add($modal);
        return $modal;
    }

    private function correctorAssignmentAuto(): void
    {
        $data = $this->buildAutoAssignmentsModal()->withRequest($this->request)->getData();

        $task_id = null;
        if ($this->getSettings()->getMultiTasks()) {
            $task_id = (int) ($data['task'] ?? null);
            if ($task_id == 0) {
                $task_id = null;
            }
        }

        $filter = AssignFilter::tryFrom($data['filter'] ?? null) ?? AssignFilter::ALL;
        $assigned = $this->assignment_service->assignMissing($filter, $task_id);

        if ($assigned == 0) {
            $this->failure($this->plugin->txt('0_assigned_correctors'), true);
        } elseif ($assigned == 1) {
            $this->success($this->plugin->txt('1_assigned_corrector'), true);
        } else {
            $this->success(sprintf($this->plugin->txt('n_assigned_correctors'), $assigned), true);
        }
        $this->ctrl->redirect($this);
    }

    private function correctorAssignmentSpreadsheetExportAll(): void
    {
        $this->assignment_service->exportAssignmentSpreadsheet(false);
    }

    private function correctorAssignmentSpreadsheetExportAuthorized(): void
    {
        $this->assignment_service->exportAssignmentSpreadsheet(true);
    }

    private function correctorAssignmentSpreadsheetImport(): void
    {
        // handle a confirmed upload after warnings are shown
        if ($this->get->has('confirmed_upload_id')) {
            $data = $this->assignment_service->importSpreadsheet($this->get->string('confirmed_upload_id'));
            $result = $this->assignment_service->assignSpreadsheetData($data, false);
            $this->system_api->tempStorage()->deleteFile($this->get->string('confirmed_upload_id'));
            $this->tpl->setOnScreenMessage("success", $this->plugin->txt('corrector_assignments_import_success'), true);
            $this->ctrl->redirect($this);
        }

        $upload_handler = new \ilLongEssayAssessmentUploadHandlerGUI(
            $this->system_api->tempStorage(),
            $this->plugin->dic()->uploadTempFile()
        );

        $form = $this->ui_factory->input()->container()->form()->standard(
            $this->ctrl->getFormAction($this, "correctorAssignmentSpreadsheetImport"),
            ["excel" => $this->ui_factory->input()->field()->file(
                $upload_handler,
                $this->plugin->txt("corrector_assignments_import"),
                $this->plugin->txt($this->getSettings()->getMultiTasks() ? "assignment_excel_import_info_multi" : "assignment_excel_import_info"),
            )->withRequired(true)]
        );
        $components = [$form];

        if ($this->request->getMethod() === "POST") {
            $form = $form->withRequest($this->request);
            $components = [$form];

            if ($data = $form->getData()) {
                $upload_id = (string) current($data['excel']);
                $stored = $this->system_api->tempStorage()->saveFile(
                    $upload_handler->getApiStream($upload_id),
                    $upload_handler->getApiInfo($upload_id)
                );

                try {
                    $data = $this->assignment_service->importSpreadsheet($stored->getId());
                    $result = $this->assignment_service->assignSpreadsheetData($data, true);
                    if ($result->isFailed()) {
                        $message = $this->ui_factory->messageBox()->failure(
                            $this->plugin->txt('corrector_assignments_import_failure') .
                                $this->renderer->render($this->ui_factory->listing()->unordered($result->failures()))
                        );
                        $this->system_api->tempStorage()->deleteFile($stored->getId());
                        $components = array_merge([$message], $components);

                    } elseif ($result->hasNotes()) {
                        $this->ctrl->setParameter($this, 'confirmed_upload_id', $stored->getId());
                        $message = $this->ui_factory->messageBox()->confirmation(
                            $this->plugin->txt('corrector_assignments_import_warning') .
                            $this->renderer->render($this->ui_factory->listing()->unordered($result->notes()))
                        )->withButtons([
                            $this->ui_factory->button()->primary(
                                $this->plugin->txt('corrector_assignments_import'),
                                $this->ctrl->getLinkTarget($this, 'correctorAssignmentSpreadsheetImport')
                            ),
                            $this->ui_factory->button()->standard(
                                $this->lng->txt('cancel'),
                                $this->ctrl->getLinkTarget($this)
                            ),
                        ]);
                        $components = array_merge([$message], $components);
                    } else {
                        $this->tpl->setOnScreenMessage("success", $this->plugin->txt('corrector_assignments_import_success'), true);
                        $this->assignment_service->assignSpreadsheetData($data, false);
                        $this->system_api->tempStorage()->deleteFile($stored->getId());
                        $this->ctrl->redirect($this);
                    }

                } catch (\Exception $exception) {
                    $this->system_api->tempStorage()->deleteFile($stored->getId());
                    $this->tpl->setOnScreenMessage("failure", $this->plugin->txt("corrector_assignments_import_failure") . $exception->getMessage(), false);
                }
            }
        } else {
            $this->info($this->plugin->txt("change_corrector_info"));
        }

        $this->tpl->setContent($this->renderer->render($components));
    }

    public function getTableActions(): array
    {
        return [
            $this->downloadWrittenPdfAction(),
            $this->downloadCorrectedPdfAction(),
            $this->mailToWriterOrCorrectorAction(),
            $this->changeCorrectorAction(),
            $this->setUnsubmittedAsFinalizedAction(),
            $this->removeAuthorizationsAction(),
            $this->exportTableAction(),
        ];
    }

    /**
     * @param CorrectionItem[] $items
     */
    private function getTableActionInfoField(array $items): Input
    {
        return $this->plugin_ui_factory->field()->info($this->plugin->txt('writing_parts'))
             ->withInfo($this->ui_factory->listing()->unordered(
                 array_map(fn(CorrectionItem $item) => $item->getWriterName()
                  . ($this->object->getMultiTasks() ? ', ' . $item->getTaskSettings()->getTitle() : ''), $items)
             ));
    }

    protected function hasLocations(): bool
    {
        return !empty($this->getLocations());
    }

    protected function getLocations(): array
    {
        return $this->location ??= $this->assessment_api->location()->all();
    }

    protected function getLocation(?int $id): ?Location
    {
        if ($id === null) {
            return null;
        }

        $location = $this->getLocations();
        return $location[$id] ?? null;
    }

    protected function getSettings(): OrgaSettings
    {
        return $this->settings ??= $this->assessment_api->orgaSettings()->get();
    }

    protected function getCorrectionSettings(): CorrectionSettings
    {
        return $this->correction_settings ??= $this->assessment_api->correctionSettings()->get();
    }
}
