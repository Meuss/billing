<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $names = fn (array $pairs): array => array_map(
            fn (string $en, string $fr): array => ['fr' => $fr, 'en' => $en],
            array_keys($pairs),
            $pairs,
        );

        $this->migrator->add('documents.default_sections', $names([
            'Design' => 'Design',
            'Development' => 'Développement',
            'Testing and launch' => 'Tests et mise en ligne',
            'Project management' => 'Gestion de projet',
        ]));

        $this->migrator->add('documents.default_checklist', $names([
            'Hosting' => 'Hébergement',
            'Domain name' => 'Nom de domaine',
            'Email' => 'E-mail',
            'Paid licences and services' => 'Licences et services payants',
            'Content and copywriting' => 'Contenu et rédaction',
            'Images' => 'Images',
            'Translations' => 'Traductions',
            'Content migration' => 'Migration du contenu',
            'Testing' => 'Tests',
            'Browser and mobile checks' => 'Vérifications navigateurs et mobiles',
            'Accessibility' => 'Accessibilité',
            'SEO' => 'Référencement (SEO)',
            'Analytics' => 'Statistiques de visite',
            'Privacy and cookies' => 'Protection des données et cookies',
            'Training' => 'Formation',
            'Project management and meetings' => 'Gestion de projet et séances',
            'Revision rounds' => 'Cycles de corrections',
            'Launch' => 'Mise en ligne',
            'Maintenance and support' => 'Maintenance et support',
            'Backups and security updates' => 'Sauvegardes et mises à jour de sécurité',
        ]));

        // Headings only: the wording is the freelancer's to write.
        $clauses = [
            'Payment' => 'Paiement',
            'Changes to scope' => 'Modifications du périmètre',
            'Client responsibilities' => 'Responsabilités du client',
            'Ownership' => 'Propriété',
            'Confidentiality' => 'Confidentialité',
            'Liability' => 'Responsabilité',
            'Termination' => 'Résiliation',
            'Governing law' => 'Droit applicable',
        ];
        $this->migrator->add('documents.default_clauses', array_map(
            fn (string $en, string $fr): array => ['title_fr' => $fr, 'title_en' => $en, 'body_fr' => '', 'body_en' => ''],
            array_keys($clauses),
            $clauses,
        ));
    }
};
