<?php

namespace spec\Akeneo\Tool\Bundle\BatchBundle\Notification;

use Akeneo\Platform\Bundle\NotificationBundle\Email\MailNotifierInterface;
use Akeneo\Tool\Component\Batch\Job\BatchStatus;
use Akeneo\Tool\Component\Batch\Model\JobExecution;
use Akeneo\Tool\Component\Batch\Model\JobInstance;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

class MailNotifierSpec extends ObjectBehavior
{
    function let(
        LoggerInterface $logger,
        TokenStorageInterface $tokenStorage,
        Environment $twig,
        MailNotifierInterface $mailer
    ): void {
        $twig->render(Argument::type('string'), Argument::type('array'))->willReturn('');
        $this->beConstructedWith($logger, $tokenStorage, $twig, $mailer);
        $this->setRecipients(['test@akeneo.com']);
    }

    public function it_notifies_a_successful_job(
        JobExecution $jobExecution,
        JobInstance $jobInstance,
        MailNotifierInterface $mailer,
    ): void {
        $batchStatus = new BatchStatus(BatchStatus::COMPLETED);
        $jobExecution->getStatus()->willReturn($batchStatus);
        $jobInstance->getLabel()->willReturn('An export');
        $jobExecution->getJobInstance()->willReturn($jobInstance);

        $mailer->notify(
            ['test@akeneo.com'],
            'Akeneo successfully completed your "An export" job',
            Argument::any(),
            Argument::any()
        )->shouldBeCalled();

        $this->notify($jobExecution);
    }

    public function it_notifies_a_failed_job(
        JobExecution $jobExecution,
        JobInstance $jobInstance,
        MailNotifierInterface $mailer,
    ): void {
        $batchStatus = new BatchStatus(BatchStatus::UNKNOWN);
        $jobExecution->getStatus()->willReturn($batchStatus);
        $jobInstance->getLabel()->willReturn('Mass Edith');
        $jobExecution->getJobInstance()->willReturn($jobInstance);

        $mailer->notify(
            ['test@akeneo.com'],
            'Akeneo completed your "Mass Edith" job with errors',
            Argument::any(),
            Argument::any()
        )->shouldBeCalled();

        $this->notify($jobExecution);
    }

    public function it_should_log_error_if_notification_failed(
        JobExecution $jobExecution,
        JobInstance $jobInstance,
        MailNotifierInterface $mailer,
        LoggerInterface $logger,
    ): void {
        $batchStatus = new BatchStatus(BatchStatus::COMPLETED);
        $jobExecution->getStatus()->willReturn($batchStatus);
        $jobInstance->getLabel()->willReturn('An export');
        $jobExecution->getJobInstance()->willReturn($jobInstance);

        $mailer->notify(
            Argument::any(),
            Argument::any(),
            Argument::any(),
            Argument::any()
        )->willThrow(\Throwable::class);

        $logger->error(Argument::any(), Argument::any())->shouldBeCalled();

        $this->notify($jobExecution);
    }

    public function it_renders_the_text_email_with_strict_variables(
        JobExecution $jobExecution,
        JobInstance $jobInstance,
        MailNotifierInterface $mailer,
        LoggerInterface $logger,
        Environment $twig,
    ): void {
        $batchTemplates = new FilesystemLoader();
        $batchTemplates->addPath(__DIR__ . '/../../Resources/views', 'AkeneoBatch');
        $parentTemplate = new ArrayLoader([
            '@PimNotification/Email/notification.txt.twig' => '{% block emailMessage %}{% endblock %}',
        ]);
        $strictTwig = new Environment(new ChainLoader([$parentTemplate, $batchTemplates]), ['strict_variables' => true]);
        $strictTwig->addFilter(new TwigFilter('trans', 'strval'));
        $strictTwig->addFunction(new TwigFunction('path', 'strval'));
        $strictTwig->addGlobal('akeneo_pim_url', '');
        $twig->render('@AkeneoBatch/Email/notification.txt.twig', Argument::type('array'))
            ->will(function (array $arguments) use ($strictTwig): string {
                return $strictTwig->render(...$arguments);
            });

        $this->setRecipients(['test@akeneo.com']);
        $jobExecution->getStatus()->willReturn(new BatchStatus(BatchStatus::COMPLETED));
        $jobExecution->getJobInstance()->willReturn($jobInstance);
        $jobExecution->getStartTime()->willReturn(new \DateTime());
        $jobExecution->getEndTime()->willReturn(new \DateTime());
        $jobExecution->getStepExecutions()->willReturn([]);
        $jobInstance->getLabel()->willReturn('An export');

        $logger->error(Argument::cetera())->shouldNotBeCalled();
        $mailer->notify(
            ['test@akeneo.com'],
            'Akeneo successfully completed your "An export" job',
            Argument::containingString('Akeneo successfully completed your "An export" job.'),
            ''
        )->shouldBeCalled();

        $this->notify($jobExecution);
    }
}
