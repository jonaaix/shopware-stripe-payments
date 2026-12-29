<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Aaix\StripePayments\Datev\Dispatch\DispatchMailer;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

final class Migration1798475460AddDatevMailTemplate extends MigrationStep
{
    private const TYPE_NAMES = [
        'de' => 'Stripe: DATEV-Versand',
        'en' => 'Stripe: DATEV dispatch',
        'es' => 'Stripe: envío DATEV',
        'fr' => 'Stripe : envoi DATEV',
        'it' => 'Stripe: invio DATEV',
        'nl' => 'Stripe: DATEV-verzending',
        'pl' => 'Stripe: wysyłka DATEV',
    ];
    private const SUBJECT = 'DATEV-Buchungsstapel Stripe, {{ firstDay }}{% if lastDay != firstDay %} bis {{ lastDay }}{% endif %}';
    private const PLAIN = <<<'TWIG'
        Guten Tag,

        im Anhang finden Sie die Stripe-Buchungen{% if shopName %} von {{ shopName }}{% endif %} vom {{ firstDay }}{% if lastDay != firstDay %} bis {{ lastDay }}{% endif %} für den Import in DATEV.

        Stripe-Konto: {{ accountName }}
        Buchungen: {{ bookingCount }}
        {% if fileNames|length > 1 %}
        Jeder Kalendermonat hat eine eigene Datei:
        {% for fileName in fileNames %}
        - {{ fileName }}
        {% endfor %}
        {% endif %}

        Diese E-Mail wurde automatisch verschickt.
        TWIG;
    private const HTML = <<<'TWIG'
        <div style="font-family: arial, sans-serif; font-size: 14px; line-height: 1.5;">
            <p>Guten Tag,</p>
            <p>im Anhang finden Sie die Stripe-Buchungen{% if shopName %} von {{ shopName }}{% endif %} vom {{ firstDay }}{% if lastDay != firstDay %} bis {{ lastDay }}{% endif %} für den Import in DATEV.</p>
            <p>
                Stripe-Konto: {{ accountName }}<br>
                Buchungen: {{ bookingCount }}
            </p>
            {% if fileNames|length > 1 %}
            <p>Jeder Kalendermonat hat eine eigene Datei:</p>
            <ul>
                {% for fileName in fileNames %}
                <li>{{ fileName }}</li>
                {% endfor %}
            </ul>
            {% endif %}
            <p>Diese E-Mail wurde automatisch verschickt.</p>
        </div>
        TWIG;

    public function getCreationTimestamp(): int
    {
        return 1798475460;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SELECT 1 FROM mail_template_type WHERE technical_name = ?', [DispatchMailer::TEMPLATE_TYPE]) !== false) {
            return;
        }
        $connection->transactional(static function (Connection $connection): void {
            $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
            $typeId = Uuid::randomBytes();
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template_type', ['id' => $typeId, 'technical_name' => DispatchMailer::TEMPLATE_TYPE, 'available_entities' => '{}', 'created_at' => $now]);
            $connection->insert('mail_template', ['id' => $templateId, 'mail_template_type_id' => $typeId, 'system_default' => 1, 'created_at' => $now]);

            $languages = $connection->fetchAllKeyValue('SELECT language.id, locale.code FROM language INNER JOIN locale ON locale.id = language.locale_id');
            foreach ($languages as $languageId => $locale) {
                $language = substr($locale, 0, 2);
                $isDefault = $languageId === Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM);
                if (!$isDefault && !isset(self::TYPE_NAMES[$language])) {
                    continue;
                }
                $name = self::TYPE_NAMES[$language] ?? self::TYPE_NAMES['en'];
                $connection->insert('mail_template_type_translation', ['mail_template_type_id' => $typeId, 'language_id' => $languageId, 'name' => $name, 'created_at' => $now]);
                // The e-mail goes to a German tax advisor, so there is only a German text.
                if ($isDefault || $language === 'de') {
                    $connection->insert('mail_template_translation', [
                        'mail_template_id' => $templateId,
                        'language_id' => $languageId,
                        'sender_name' => '{{ shopName }}',
                        'subject' => self::SUBJECT,
                        'description' => $name,
                        'content_html' => self::HTML,
                        'content_plain' => self::PLAIN,
                        'created_at' => $now,
                    ]);
                }
            }
        });
    }

    public static function remove(Connection $connection): void
    {
        $connection->executeStatement(
            'DELETE template FROM mail_template template
             INNER JOIN mail_template_type type ON type.id = template.mail_template_type_id
             WHERE type.technical_name = ?',
            [DispatchMailer::TEMPLATE_TYPE],
        );
        $connection->delete('mail_template_type', ['technical_name' => DispatchMailer::TEMPLATE_TYPE]);
    }
}
