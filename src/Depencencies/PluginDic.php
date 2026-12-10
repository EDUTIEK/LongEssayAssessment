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

namespace ILIAS\Plugin\LongEssayAssessment\Dependencies;

use Edutiek\AssessmentService\Assessment\Api\Factory as AssessmentFactory;
use Edutiek\AssessmentService\Assessment\Api\ForClients as AssessmentApi;
use Edutiek\AssessmentService\Assessment\Api\ForCron as CronApi;
use Edutiek\AssessmentService\Assessment\Api\ForRest as RestApi;
use Edutiek\AssessmentService\EssayTask\Api\Factory as EssayTaskFactory;
use Edutiek\AssessmentService\EssayTask\Api\ForClients as EssayTaskApi;
use Edutiek\AssessmentService\System\Api\Factory as SystemFactory;
use Edutiek\AssessmentService\System\Api\ForClients as SystemClientApi;
use Edutiek\AssessmentService\System\Api\ConstraintCollectors as ConstraintApi;
use Edutiek\AssessmentService\System\Api\EventDispatchers as EventApi;
use Edutiek\AssessmentService\System\Api\ForServices as SystemServicesApi;
use Edutiek\AssessmentService\System\EventHandling\Dispatcher;
use Edutiek\AssessmentService\Task\Api\Factory as TaskFactory;
use Edutiek\AssessmentService\Task\Api\ForClients as TaskClientApi;
use Edutiek\AssessmentService\Task\Api\ForTypes as TaskTypesApi;
use Edutiek\AssessmentService\Views\Api\Factory as ViewsFactory;
use Edutiek\AssessmentService\Views\Api\ForClients as ViewsClientApi;
use Edutiek\AssessmentService\Views\Api\ForRest as ViewsRestApi;
use ILIAS\Data\UUID\Factory as UUIDFactory;
use ILIAS\DI\Container;
use ILIAS\Plugin\LongEssayAssessment\Common\Constraints\DataConstraints;
use ILIAS\Plugin\LongEssayAssessment\Common\RecordRepo\Generate;
use ILIAS\Plugin\LongEssayAssessment\Common\Session\SessionValues;
use ILIAS\Plugin\LongEssayAssessment\Common\Upload\UploadTempFile;
use ILIAS\Plugin\LongEssayAssessment\Setup\ModelObjective;
use ILIAS\Plugin\LongEssayAssessment\System\Context\Service as ContextService;
use ILIAS\Plugin\LongEssayAssessment\UI\Factory;
use ILIAS\Plugin\LongEssayAssessment\UI\IconFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\Input\InputFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\Item\ItemFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\PluginTemplateFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\Protocol\Factory as ProtocolFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\Statistic\StatisticFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\Table\Factory as TableFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\Table\Storage as TableStorage;
use ILIAS\Plugin\LongEssayAssessment\UI\Tree\TreeFactory;
use ILIAS\Plugin\LongEssayAssessment\UI\UIService;
use ILIAS\Plugin\LongEssayAssessment\UI\Viewer\ViewerFactory;
use ilLongEssayAssessmentPlugin;
use ILIAS\Plugin\LongEssayAssessment\UI\Container\ContainerFactory;

/**
 * Local Dependency Injection Container of the Plugin
 */
class PluginDic
{
    protected static ?self $instance = null;
    protected Container $dic;
    protected ilLongEssayAssessmentPlugin $plugin;

    /**
     * Get the dependency injection container of the plugin
     * Initialize the ui components and the assessment-service
     */
    public static function getInstance(Container $dic, ilLongEssayAssessmentPlugin $plugin): self
    {
        return (self::$instance ??= new self($dic, $plugin));
    }

    protected function __construct(Container $dic, ilLongEssayAssessmentPlugin $plugin)
    {
        $this->dic = $dic;
        $this->plugin = $plugin;
    }

    /**
     * Init the UI components of the plugin
     * The closures may lazy-load assessment service components
     */
    public function initUI(): self
    {
        $dic = $this->dic;
        if ($dic->offsetExists(DataConstraints::class)) {
            return $this;
        }

        $dic[DataConstraints::class] = function () use ($dic) {
            return new DataConstraints(
                new \ILIAS\Data\Factory(),
                $dic->language()
            );
        };

        $dic[PluginTemplateFactory::class] = function () use ($dic) {
            return new PluginTemplateFactory(
                $dic["ui.template_factory"],
                $this->plugin,
                $dic->ui()->mainTemplate()
            );
        };

        $dic[IconFactory::class] = function () use ($dic) {
            return new IconFactory($dic->ui()->factory()->symbol()->icon());
        };

        $dic[Factory::class] = function (Container $dic) {
            $data_factory = new \ILIAS\Data\Factory();
            $refinery = new \ILIAS\Refinery\Factory($data_factory, $dic["lng"]);

            // lazy, needed for format functions
            $this->initService();

            return new Factory(
                $dic->ui()->factory(),
                new ContainerFactory(),
                new InputFactory(
                    $dic->ui()->factory()->input()->field(),
                    $dic["ui.signal_generator"],
                    $data_factory,
                    $refinery,
                    $dic->language()
                ),
                $dic[IconFactory::class],
                new ItemFactory(
                    $dic->ui()->factory()->symbol()->icon(),
                    $this->plugin(),
                    $dic["ui.signal_generator"]
                ),
                new StatisticFactory(),
                new ViewerFactory(),
                new TableFactory(
                    $this,
                    $dic->ui()->factory(),
                    new \ILIAS\UI\Implementation\Component\Table\Factory(
                        $dic["ui.signal_generator"],
                        $dic['ui.factory.input.viewcontrol'],
                        $dic['ui.factory.input.container.viewcontrol'],
                        $dic["ui.data_factory"],
                        $dic["ui.factory.table.column"],
                        new \ILIAS\UI\Implementation\Component\Table\Action\Factory(),
                        new TableStorage($dic->user()),
                        new \ILIAS\UI\Implementation\Component\Table\DataRowBuilder(),
                        new \ILIAS\UI\Implementation\Component\Table\OrderingRowBuilder()
                    ),
                    $dic->uiService(),
                    $dic->ui()->renderer(),
                    $dic->refinery(),
                    $dic->http()->wrapper()->query(),
                    $dic->http()->request(),
                    $dic->fileDelivery(),
                    $dic->language(),
                    $this->system()->format($dic->user()->getId())
                ),
                new TreeFactory(
                    $this->plugin(),
                    $dic["ui.factory.tree"],
                    $dic["ui.factory.symbol.icon"],
                    $dic->repositoryTree(),
                    $dic->access(),
                    $dic->user(),
                    $dic->language(),
                    $dic->http(),
                    $dic->refinery(),
                    $dic->ui()->factory(),
                    $dic->ui()->renderer()
                ),
                new ProtocolFactory(
                    $dic[IconFactory::class],
                    $dic->ui()->factory(),
                    $this->plugin(),
                    $dic->http(),
                    $dic->refinery()
                ),
                new \ILIAS\Plugin\LongEssayAssessment\UI\LiveStatusPanel\Factory()
            );
        };

        $dic[UploadTempFile::class] = function (Container $dic) {
            // lazy, needed for hashAlgo
            $this->initService();

            return new UploadTempFile(
                $dic->filesystem(),
                $dic->upload(),
                $this->sessionValues(UploadTempFile::class),
                new UUIDFactory(),
                $this->system()->config()->getConfig()->getHashAlgo()
            );
        };

        $dic[UIService::class] = function (Container $dic) {
            return new UIService($this->plugin, $dic["lng"], $dic["refinery"]);
        };

        return $this;
    }

    /**
     * Init the assessment service (with autoload)
     *
     * To avoid conflicts with ILIAS dependencies, this should only be called:
     *  - For the GUI of the plugin
     *  - For the entry points of REST calls
     *  - For a cron job of the plugin
     */
    public function initService(): self
    {
        $dic = $this->dic;
        if ($dic->offsetExists(Generate::class)) {
            return $this;
        }

        require_once __DIR__ . '/../../vendor/autoload.php';

        // Generation of data model artifacts

        $dic[Generate::class] = function (Container $dic) {
            return new Generate(ModelObjective::PATH());
        };

        // Dependencies of the assessment service components

        $dic[SystemDic::class] = function (Container $dic) {
            return new SystemDic($dic);
        };
        $dic[AssessmentDic::class] = function (Container $dic) {
            return new AssessmentDic($dic);
        };
        $dic[EssayTaskDic::class] = function (Container $dic) {
            return new EssayTaskDic($dic);
        };
        $dic[TaskDic::class] = function (Container $dic) {
            return new TaskDic($dic);
        };
        $dic[ViewDic::class] = function (Container $dic) {
            return new ViewDic($dic);
        };

        // Factories of the assessment service components

        $dic[SystemFactory::class] = function (Container $dic) {
            return new SystemFactory($dic[SystemDic::class]);
        };
        $dic[AssessmentFactory::class] = function (Container $dic) {
            return new AssessmentFactory($dic[AssessmentDic::class]);
        };
        $dic[EssayTaskFactory::class] = function (Container $dic) {
            return new EssayTaskFactory($dic[EssayTaskDic::class]);
        };
        $dic[TaskFactory::class] = function (Container $dic) {
            return new TaskFactory($dic[TaskDic::class]);
        };
        $dic[ViewsFactory::class] = function (Container $dic) {
            return new ViewsFactory($dic[ViewDic::class]);
        };

        // Sub factories for assessment service components

        $dic[SystemServicesApi::class] = function (Container $dic) {
            return $dic[SystemFactory::class]->forServices();
        };

        $dic[TaskTypesApi::class] = function (Container $dic) {
            return $dic[TaskFactory::class]->forTypes();
        };

        $dic[TypeApis::class] = function (Container $dic) {
            return new TypeApis(
                $dic[EssayTaskFactory::class]->forServices()
            );
        };

        $dic[ViewsRestApi::class] = function (Container $dic) {
            return $dic[ViewsFactory::class]->forRest();
        };

        // Constraint Handling

        $dic[ConstraintApi::class] = function (Container $dic) {
            return $dic[SystemFactory::class]->constraintCollectors([
                $dic[AssessmentFactory::class]->forConstraints(),
                $dic[EssayTaskFactory::class]->forConstraints(),
                $dic[TaskFactory::class]->forConstraints(),
            ]);
        };

        // Event Handling

        $dic[EventApi::class] = function (Container $dic) {
            return $dic[SystemFactory::class]->eventDispatchers([
                $dic[AssessmentFactory::class]->forEvents(),
                $dic[EssayTaskFactory::class]->forEvents(),
                $dic[TaskFactory::class]->forEvents(),
                $dic[SystemFactory::class]->forEvents()
            ]);
        };

        return $this;
    }

    public function constraints(): DataConstraints
    {
        return $this->dic[DataConstraints::class];
    }

    public function plugin(): ilLongEssayAssessmentPlugin
    {
        return $this->plugin;
    }

    public function uiFactory(): Factory
    {
        return $this->dic[Factory::class];
    }

    public function uiService(): UIService
    {
        return $this->dic[UIService::class];
    }

    public function sessionValues(string $class, ?int $ass_id = null, ?int $task_id = null): SessionValues
    {
        return new SessionValues($class, $ass_id, $task_id);
    }

    public function uploadTempFile(): UploadTempFile
    {
        return $this->dic[UploadTempFile::class];
    }

    public function system(): SystemClientApi
    {
        return ($this->dic[SystemFactory::class])->forClients();
    }

    public function assessment(int $ass_id, int $user_id): AssessmentApi
    {
        return ($this->dic[AssessmentFactory::class])->forClients($ass_id, $user_id);
    }

    public function cron(int $user_id): CronApi
    {
        return ($this->dic[AssessmentFactory::class])->forCron($user_id);
    }

    public function rest(): RestApi
    {
        return ($this->dic[AssessmentFactory::class])->forRest();
    }

    public function task(int $ass_id, int $user_id): TaskClientApi
    {
        return ($this->dic[TaskFactory::class])->forClients($ass_id, $user_id);
    }

    public function essayTask(int $ass_id, int $user_id): EssayTaskApi
    {
        return ($this->dic[EssayTaskFactory::class])->forClients($ass_id, $user_id);
    }

    public function context(int $ref_id): ContextService
    {
        return $this->dic[ContextService::class . "_$ref_id"] ??= new ContextService($ref_id, $this->dic->repositoryTree());
    }

    public function view(): ViewsClientApi
    {
        return $this->dic[ViewsFactory::class]->forClients();
    }

    public function eventDispatcher(): Dispatcher
    {
        return $this->dic[EventApi::class]->systemDispatcher($this->dic->user()->getId());
    }
}
