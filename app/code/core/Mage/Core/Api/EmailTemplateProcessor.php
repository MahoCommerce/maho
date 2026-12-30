<?php

/**
 * Give an email template write to the email template service.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

namespace Mage\Core\Api;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;

final class EmailTemplateProcessor extends \Maho\ApiPlatform\Processor
{
    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?EmailTemplate
    {
        $this->requireUser();
        $service = \Mage::getService('core/email_template');
        $template = isset($uriVariables['id']) ? $service->getById((int) $uriVariables['id']) : $service->newTemplate();
        $oldData = $template->getId() ? $template->getData() : null;

        if ($operation instanceof DeleteOperationInterface) {
            $service->delete($template);
            $this->logApiActivity('email_template', 'delete', $oldData, null, (int) $uriVariables['id']);
            return null;
        }

        /** @var EmailTemplate $data */
        $sent = $this->sentProperties($operation, $context);
        $data->applyToModel($template, $sent, $oldData === null ? null : $service->newTemplate());
        if (self::isSent('templateType', $sent)) {
            // The service refuses the type 0, which stands for a name that is not text, html or builder
            $template->setTemplateType($data->templateType === null ? $service->newTemplate()->getTemplateType() : EmailTemplate::TYPES[$data->templateType] ?? 0);
        }

        $service->save($template);
        $this->logApiActivity('email_template', $oldData === null ? 'create' : 'update', $oldData, $template);

        return EmailTemplate::fromModel($template);
    }
}
