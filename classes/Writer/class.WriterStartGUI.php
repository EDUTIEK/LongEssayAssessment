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

namespace ILIAS\Plugin\LongEssayAssessment\Writer;

use Edutiek\AssessmentService\Assessment\Data\ExportType;
use Edutiek\AssessmentService\Assessment\Data\ReviewMode;
use Edutiek\AssessmentService\Assessment\Data\WritingTask;
use ILIAS\Data\ReferenceId;
use ILIAS\Plugin\LongEssayAssessment\BaseGUI;
use Edutiek\AssessmentService\Task\Data\ResourceType;
use Edutiek\AssessmentService\System\File\Disposition;
use ILIAS\Plugin\LongEssayAssessment\System\Data\FileInfo;
use ILIAS\Plugin\LongEssayAssessment\BaseObjectData;
use Edutiek\AssessmentService\Assessment\Permissions\ReadService;
use Edutiek\AssessmentService\Assessment\Data\OrgaSettings;
use Edutiek\AssessmentService\Assessment\Data\Writer as Writer;
use Edutiek\AssessmentService\Assessment\WorkingTime\FullService as WorkingTime;
use Edutiek\AssessmentService\EssayTask\Data\WritingSettings as WritingSettings;
use Edutiek\AssessmentService\EssayTask\Data\WritingType;
use ILIAS\StaticURL\Builder\StandardURIBuilder;
use Edutiek\AssessmentService\System\Config\Frontend;
use ILIAS\Plugin\LongEssayAssessment\Jump;
use ILIAS\UI\Component\Modal\RoundTrip;
use ILIAS\Data\Password;
use ILIAS\UI\Implementation\Component\Input\Container\Form\Standard;
use ILIAS\Plugin\LongEssayAssessment\UI\Viewer\HtmlContent;
use Edutiek\AssessmentService\System\Data\HeadlineScheme;

/**
 * @ilCtrl_isCalledBy ILIAS\Plugin\LongEssayAssessment\Writer\WriterStartGUI: ilObjLongEssayAssessmentGUI
 * @ilCtrl_Calls ILIAS\Plugin\LongEssayAssessment\Writer\WriterStartGUI:
 */
class WriterStartGUI extends BaseGUI
{
    private readonly ReadService $perms;
    private readonly OrgaSettings $orga_settings;
    private readonly WritingSettings $writing_settings;
    private Writer $writer;
    private WorkingTime $working_time;


    public function __construct(BaseObjectData $object)
    {
        parent::__construct($object);
        $this->perms = $this->assessment_api->permissions($this->object->getContextId());
        $this->orga_settings = $this->assessment_api->orgaSettings()->get();
        $this->writing_settings = $this->essay_task_api->writingSettings()->get();

        // get or create - permission is already checked
        $this->writer = $this->assessment_api->writer()->oneByUserId($this->user->getId())
            ?? $this->assessment_api->writer()->new()
                ->setAssId($this->object->getAssId())
                ->setUserId($this->user->getId());
        $this->working_time = $this->assessment_api->workingTime($this->writer);
    }

    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd('showStartPage');
        match ($cmd) {
            'showStartPage',
            'startWorking',
            'continueWriting',
            'startWritingReview',
            'downloadWriterPdf',
            'downloadCorrectedPdf',
            'deliverCorrectedPdf',
            'viewCorrectedPdf',
            'downloadCorrectionReportsPdf',
            'downloadResourceFile',
            'viewDescription',
            'viewClosingMessage',
            'viewInstructions',
            'deliverInstructions',
            'downloadInstructions',
            'viewSolution',
            'deliverSolution',
            'downloadSolution' => $this->$cmd(),
            default => $this->tpl->setContent('unknown command: ' . $cmd),
        };
    }

    public function showStartPage(): void
    {
        if (!empty($this->orga_settings->getForwardingUrl())
            && !empty($this->writer->getWritingAuthorized())
            && $this->get->has('returned')) {
            $this->ctrl->redirectToURL($this->orga_settings->getForwardingUrl());
            return;
        }

        $this->fillStartToolbar();
        $start_page = new StartPageGUI($this->object, $this->writer, $this);
        $this->add($start_page->build());

        $this->show();
    }

    private function fillStartToolbar(): void
    {
        $lock_name = 'edutiek-assessment-writer';
        $lock_message = $this->plugin->txt('message_writer_already_open');

        if (!$this->working_time->isStarted()) {
            if ($this->perms->canWrite()) {
                $this->add($modal = $this->buildStartModal());
                $button = $this->ui_factory->button()->primary(
                    $this->plugin->txt('start_working'),
                    '#'
                )->withOnClick($modal->getShowSignal());
                if ($this->writing_settings->getWritingType() === WritingType::ESSAY_EDITOR) {
                    $button = $this->withInstanceLockCheck($button, $lock_name, $lock_message);
                }
                $this->toolbar->addComponent($button);
            }
        } else {
            switch ($this->writing_settings->getWritingType()) {
                case WritingType::ESSAY_EDITOR:
                    if ($this->perms->canWrite()) {
                        if ($this->orga_settings->getStartPassword()) {
                            $this->add($modal = $this->buildContinueModal());
                            $button = $this->ui_factory->button()->primary(
                                $this->plugin->txt('continue_writing'),
                                '#'
                            )->withOnClick($modal->getShowSignal());
                        } else {
                            $button = $this->ui_factory->button()->primary(
                                $this->plugin->txt('continue_writing'),
                                $this->ctrl->getLinkTarget($this, 'continueWriting')
                            );
                        }
                        $this->toolbar->addComponent($this->withInstanceLockCheck($button, $lock_name, $lock_message));
                    } elseif ($this->perms->canReviewWrittenAssessment() && !$this->writer->getWritingAuthorized()) {
                        $button = $this->ui_factory->button()->standard(
                            $this->plugin->txt('review_writing'),
                            $this->ctrl->getLinkTarget($this, 'startWritingReview')
                        );
                        $this->toolbar->addComponent($this->withInstanceLockCheck($button, $lock_name, $lock_message));
                    }
                    break;

                case WritingType::PDF_UPLOAD:
                    if ($this->perms->canWrite() || $this->perms->canReviewWrittenAssessment()) {
                        $this->toolbar->addComponent($this->ui_factory->button()->primary(
                            $this->plugin->txt('writer_review_pdf'),
                            $this->ctrl->getLinkTargetByClass(WriterUploadGUI::class)
                        ));
                    }
                    break;
            }
        }
    }

    private function buildStartModal(): RoundTrip
    {
        $content = [];
        $fields = [];

        $content[] = $this->ui_factory->messageBox()->confirmation(
            $this->plugin->txt($this->working_time->hasTimeLimitFromStart() ? 'start_working_time_limited' : 'start_working_time_unlimited'),
        );

        if ($this->orga_settings->getStartPassword() !== null) {
            $fields['password'] = $this->ui_factory->input()->field()->password(
                $this->plugin->txt('start_password')
            )
             ->withRevelation(true)
             ->withRequired(true)
             ->withAdditionalTransformation(
                 $this->refinery->custom()->constraint(
                     fn(Password $value): bool => $value->toString() === $this->orga_settings->getStartPassword(),
                     $this->plugin->txt('start_password_wrong'),
                 )
             );
        }

        if ($this->orga_settings->getDashboard()) {
            // needed to get the submit button shown if no other fields are added
            $fields['dashboard'] = $this->plugin_ui_factory->field()->info($this->plugin->txt('label_dashboard_active'))
            ->withInfo([
                $this->plugin_ui_factory->legacy($this->plugin->txt('message_dashboard_active')),
                $this->ui_factory->listing()->unordered([
                    $this->plugin->txt('first_access'),
                    $this->plugin->txt('last_access'),
                    $this->plugin->txt('ip_address'),
                    $this->plugin->txt('user_agent'),
                    $this->plugin->txt('client_platform'),
                    $this->plugin->txt('battery_status'),
                    $this->plugin->txt('client_hidden'),
                ])
            ]);


            $fields['accept'] = $this->ui_factory->input()->field()->checkbox(
                $this->plugin->txt('start_working_acceptance')
            )->withRequired(true)->withAdditionalTransformation($this->plugin->dic()->constraints()->checked());
        }

        // needed to get the submit button shown if no other fields are added
        $fields['dummy'] = $this->plugin_ui_factory->field()->info('');

        $modal = $this->ui_factory->modal()->roundtrip(
            $this->plugin->txt('start_working'),
            $content,
            $fields,
            $this->ctrl->getFormAction($this, 'startWorking')
        )->withSubmitLabel($this->plugin->txt('start_working'));

        return $modal;
    }

    private function buildContinueModal(): RoundTrip
    {
        $fields = [];
        if ($this->orga_settings->getStartPassword() !== null) {
            $fields['password'] = $this->ui_factory->input()->field()->password(
                $this->plugin->txt('start_password')
            )
               ->withRevelation(true)
               ->withRequired(true)
               ->withAdditionalTransformation(
                   $this->refinery->custom()->constraint(
                       fn(Password $value): bool => $value->toString() === $this->orga_settings->getStartPassword(),
                       $this->plugin->txt('start_password_wrong'),
                   )
               );
        }

        $modal = $this->ui_factory->modal()->roundtrip(
            $this->plugin->txt('continue_writing'),
            [],
            $fields,
            $this->ctrl->getFormAction($this, 'continueWriting')
        )->withSubmitLabel($this->plugin->txt('continue_writing'));

        return $modal;
    }


    public function viewDescription(): void
    {
        $this->toolbar->addComponent($this->ui_factory->button()->standard(
            $this->lng->txt('back'),
            $this->ctrl->getLinkTarget($this, 'showStartPage')
        ));

        $this->add($this->ui_factory->panel()->standard(
            $this->plugin->txt('task_description'),
            $this->plugin_ui_factory->viewer()->html(
                $this->orga_settings->getDescription(),
                HtmlContent::FOR_MESSAGE
            )
        ))->show();
    }

    public function viewClosingMessage(): void
    {
        $this->toolbar->addComponent($this->ui_factory->button()->standard(
            $this->lng->txt('back'),
            $this->ctrl->getLinkTarget($this, 'showStartPage')
        ));

        $this->add($this->ui_factory->panel()->standard(
            $this->plugin->txt('closing_message'),
            $this->plugin_ui_factory->viewer()->html(
                $this->orga_settings->getClosingMessage(),
                HtmlContent::FOR_MESSAGE
            )
        ))->show();
    }

    public function viewInstructions(): void
    {
        $this->toolbar->addComponent($this->ui_factory->button()->standard(
            $this->lng->txt('back'),
            $this->ctrl->getLinkTarget($this, 'showStartPage')
        ));

        if (!$this->perms->canViewInstructions()) {
            return;
        }
        $task_id = $this->get->integer('task_id', 0);
        $task_settings = $this->task_api->settings($task_id)->get();

        $this->add($this->ui_factory->panel()->standard(
            $this->plugin->txt('task_instructions'),
            $this->plugin_ui_factory->viewer()->html(
                $task_settings->getInstructions(),
                HtmlContent::FOR_CONTENT
            )
        ));

        $resource = $this->task_api->resource($task_id)->oneByType(ResourceType::INSTRUCTIONS);
        if ($resource) {
            $this->ctrl->saveParameter($this, 'task_id');
            $this->add($this->ui_factory->panel()->standard(
                $this->plugin->txt('task_instructions_file'),
                [
                    $this->plugin_ui_factory->viewer()->pdf(
                        $this->ctrl->getLinkTarget($this, 'deliverInstructions')
                    ),
                    $this->ui_factory->item()->standard(
                        $this->ui_factory->link()->standard(
                            $this->plugin->txt('download_instructions'),
                            $this->ctrl->getLinkTarget($this, 'downloadInstructions')
                        )
                    )->withLeadIcon($this->ui_factory->symbol()->icon()->standard('file', '', 'medium'))
                ]
            ));
        }

        $this->show();
    }

    public function downloadResourceFile(): void
    {
        $identifier = '';
        $resource_id = $this->get->integer('resource_id');
        $task_id = $this->get->integer('task_id');
        if ($resource_id === null || $task_id === null) {
            return;
        }

        $resource_api = $this->task_api->resource($task_id);
        $resource = $resource_api->one($resource_id);
        if (!$resource) {
            $this->raisePermissionError();
        }
        if (!$resource_api->isAvailable($this->orga_settings, $this->working_time, $resource)) {
            $this->raisePermissionError();
        }

        if ($resource->getType() === ResourceType::FILE && is_string($resource->getFileId())) {
            $this->system_api->fileDelivery()->sendFile($resource->getFileId(), Disposition::ATTACHMENT);
        }
    }

    /**
     * Set the working start and open the editor or redirect to the start page for pdf upload
     */
    protected function startWorking()
    {
        if (!$this->perms->canWrite()) {
            $this->raisePermissionError();
        }

        $modal = $this->buildStartModal()->withRequest($this->request);
        if ($modal->getData() === null) {
            $this->add($modal->withOnLoad($modal->getShowSignal()));
            $this->showStartPage();
            return;
        }

        $this->assessment_api->writer()->setWorkingStart($this->writer);

        if ($this->writing_settings->getWritingType() === WritingType::ESSAY_EDITOR) {
            $this->assessment_api->appService()->openWriter(
                $this->object->getContextId(),
                \ilObjLongEssayAssessmentGUI::_link($this->object->getRefId(), Jump::WRITER, true)
            );
        }

        $this->ctrl->redirect($this, 'showStartPage');
    }

    /**
     * Continue writing in the editor
     */
    protected function continueWriting()
    {
        if (!$this->perms->canWrite()) {
            $this->raisePermissionError();
        }

        if ($this->orga_settings->getStartPassword()) {
            $modal = $this->buildContinueModal()->withRequest($this->request);
            if ($modal->getData() === null) {
                $this->add($modal->withOnLoad($modal->getShowSignal()));
                $this->showStartPage();
                return;
            }
        }

        if ($this->writing_settings->getWritingType() === WritingType::ESSAY_EDITOR) {
            $this->assessment_api->appService()->openWriter(
                $this->object->getContextId(),
                \ilObjLongEssayAssessmentGUI::_link($this->object->getRefId(), Jump::WRITER, true)
            );
        }

        $this->ctrl->redirect($this, 'showStartPage');
    }


    public function startWritingReview(): void
    {
        if (!$this->perms->canReviewWrittenAssessment()) {
            $this->raisePermissionError();
        }
        $this->assessment_api->appService()->openWriter(
            $this->object->getContextId(),
            \ilObjLongEssayAssessmentGUI::_link($this->object->getRefId(), Jump::WRITER, true)
        );
    }

    public function downloadWriterPdf(): void
    {
        if (!$this->perms->canReviewWrittenAssessment()) {
            $this->raisePermissionError();
        }

        $task_id = $this->get->integer('task_id', 0);
        $this->assessment_api->export($this->object->getContextId())->downloadWritings(
            [new WritingTask($this->writer->getId(), $task_id)],
            false
        );
    }

    public function downloadCorrectedPdf(): void
    {
        if (!$this->perms->canReviewCorrectedAssessment()
            || $this->orga_settings->getReviewMode() === ReviewMode::VIEWER
        ) {
            $this->raisePermissionError();
        }

        $task_id = $this->get->integer('task_id', 0);
        $this->assessment_api->export($this->object->getContextId())->downloadCorrections(
            [new WritingTask($this->writer->getId(), $task_id)],
            false,
            $this->assessment_api->correctionSettings()->get()->getAnonymizeCorrectors(),
            Disposition::ATTACHMENT
        );
    }

    public function deliverCorrectedPdf(): void
    {
        if (!$this->perms->canReviewCorrectedAssessment()
            || $this->orga_settings->getReviewMode() === ReviewMode::DOWNLOAD) {
            $this->raisePermissionError();
        }

        $task_id = $this->get->integer('task_id', 0);
        $this->assessment_api->export($this->object->getContextId())->downloadCorrections(
            [new WritingTask($this->writer->getId(), $task_id)],
            false,
            $this->assessment_api->correctionSettings()->get()->getAnonymizeCorrectors(),
            Disposition::INLINE
        );
    }

    public function viewCorrectedPdf(): void
    {
        if (!$this->perms->canReviewCorrectedAssessment()
            || $this->orga_settings->getReviewMode() === ReviewMode::DOWNLOAD) {
            $this->raisePermissionError();
        }

        $this->toolbar->addComponent($this->ui_factory->button()->standard(
            $this->lng->txt('back'),
            $this->ctrl->getLinkTarget($this, 'showStartPage')
        ));

        $this->ctrl->saveParameter($this, 'task_id');
        $items = [
            $this->plugin_ui_factory->viewer()->pdf(
                $this->ctrl->getLinkTarget($this, 'deliverCorrectedPdf')
            ),
        ];

        if ($this->orga_settings->getReviewMode() === ReviewMode::BOTH) {
            $items[] = $this->ui_factory->item()->standard(
                $this->ui_factory->link()->standard(
                    $this->plugin->txt('download_corrected_submission'),
                    $this->ctrl->getLinkTarget($this, 'downloadCorrectedPdf')
                )
            )->withLeadIcon($this->ui_factory->symbol()->icon()->standard('file', '', 'medium'));
        }

        $this->add($this->ui_factory->panel()->standard($this->plugin->txt('view_corrected_submission'), $items));
        $this->show();
    }

    public function downloadCorrectionReportsPdf(): void
    {
        if (!$this->perms->canDownloadCorrectionReports()) {
            $this->raisePermissionError();
        }
        $this->assessment_api->export($this->object->getContextId())->downloadReport();
    }


    public function deliverInstructions(Disposition $disposition = Disposition::INLINE): void
    {
        if ($this->perms->canViewInstructions()) {
            $task_id = $this->get->integer('task_id');
            $resource = $this->task_api->resource($task_id)->oneByType(ResourceType::INSTRUCTIONS);
            if ($resource) {
                $info = $this->system_api->fileStorage()->getFileInfo($resource->getFileId());
                $info->setFileName($this->assessment_api->fileNameBuilder()->build(ExportType::INSTRUCTION, '.pdf'));
                $this->system_api->fileDelivery()->sendFile($resource->getFileId(), $disposition, $info);
            }
        }
    }

    public function downloadInstructions(): void
    {
        $this->deliverInstructions(Disposition::ATTACHMENT);
    }

    public function viewSolution(): void
    {
        $this->toolbar->addComponent($this->ui_factory->button()->standard(
            $this->lng->txt('back'),
            $this->ctrl->getLinkTarget($this, 'showStartPage')
        ));

        if (!$this->perms->canViewSolution()) {
            return;
        }

        $task_id = $this->get->integer('task_id', 0);
        $task_settings = $this->task_api->settings($task_id)->get();
        $this->add($this->ui_factory->panel()->standard(
            $this->plugin->txt('task_solution'),
            $this->plugin_ui_factory->viewer()->html(
                $task_settings->getSolution(),
                HtmlContent::FOR_CONTENT
            )
        ));

        $resource = $this->task_api->resource($task_id)->oneByType(ResourceType::SOLUTION);
        if ($resource) {
            $this->ctrl->saveParameter($this, 'task_id');
            $this->add($this->ui_factory->panel()->standard(
                $this->plugin->txt('task_solution_file'),
                [
                    $this->plugin_ui_factory->viewer()->pdf(
                        $this->ctrl->getLinkTarget($this, 'deliverSolution')
                    ),
                    $this->ui_factory->item()->standard(
                        $this->ui_factory->link()->standard(
                            $this->plugin->txt('download_solution'),
                            $this->ctrl->getLinkTarget($this, 'downloadSolution')
                        )
                    )->withLeadIcon($this->ui_factory->symbol()->icon()->standard('file', '', 'medium'))
                ]
            ));
        }

        $this->show();
    }

    public function deliverSolution(Disposition $disposition = Disposition::INLINE): void
    {
        if ($this->perms->canViewSolution()) {
            $task_id = $this->get->integer('task_id');
            $resource = $this->task_api->resource($task_id)->oneByType(ResourceType::SOLUTION);
            if ($resource) {
                $info = $this->system_api->fileStorage()->getFileInfo($resource->getFileId());
                $info->setFileName($this->assessment_api->fileNameBuilder()->build(ExportType::SOLUTION, '.pdf'));
                $this->system_api->fileDelivery()->sendFile($resource->getFileId(), $disposition, $info);
            }
        }
    }

    public function downloadSolution(): void
    {
        $this->deliverSolution(Disposition::ATTACHMENT);
    }
}
