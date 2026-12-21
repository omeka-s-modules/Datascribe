<?php
namespace Datascribe;

use Composer\Semver\Comparator;
use Datascribe\Api\Adapter\DatascribeDatasetAdapter;
use Datascribe\Api\Adapter\DatascribeItemAdapter;
use Datascribe\Api\Adapter\DatascribeProjectAdapter;
use Datascribe\Api\Adapter\DatascribeRecordAdapter;
use Datascribe\Entity\DatascribeUser;
use Datascribe\PermissionsAssertion\IsDatascribeUserAssertion;
use Datascribe\PermissionsAssertion\ReviewerCanAssertion;
use Datascribe\PermissionsAssertion\TranscriberCanAssertion;
use Omeka\Api\Exception\PermissionDeniedException;
use Omeka\Module\AbstractModule;
use Omeka\Permissions\Acl;
use Laminas\EventManager\Event;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\Mvc\MvcEvent;
use Laminas\Permissions\Acl\Assertion\AssertionAggregate;
use Laminas\ServiceManager\ServiceLocatorInterface;

class Module extends AbstractModule
{
    public function getConfig()
    {
        return include sprintf('%s/config/module.config.php', __DIR__);
    }

    public function onBootstrap(MvcEvent $event)
    {
        parent::onBootstrap($event);
        $this->addAclRules();

        // Set the corresponding visibility rules on DataScribe items.
        $em = $this->getServiceLocator()->get('Omeka\EntityManager');
        $filter = $em->getFilters()->getFilter('resource_visibility');
        $filter->addRelatedEntity('Datascribe\Entity\DatascribeItem', 'item_id');
    }

    public function install(ServiceLocatorInterface $services)
    {
        $sql = <<<'SQL'
CREATE TABLE datascribe_value (id INT UNSIGNED AUTO_INCREMENT NOT NULL, field_id INT UNSIGNED NOT NULL, record_id INT UNSIGNED NOT NULL, is_invalid TINYINT(1) DEFAULT '0' NOT NULL, is_missing TINYINT(1) DEFAULT '0' NOT NULL, is_illegible TINYINT(1) DEFAULT '0' NOT NULL, text LONGTEXT DEFAULT NULL, INDEX IDX_2FFB3B33443707B0 (field_id), INDEX IDX_2FFB3B334DFD750C (record_id), UNIQUE INDEX UNIQ_2FFB3B33443707B04DFD750C (field_id, record_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE datascribe_dataset (id INT UNSIGNED AUTO_INCREMENT NOT NULL, project_id INT UNSIGNED NOT NULL, item_set_id INT DEFAULT NULL, validated_by_id INT DEFAULT NULL, exported_by_id INT DEFAULT NULL, synced_by_id INT DEFAULT NULL, owner_id INT DEFAULT NULL, created_by_id INT DEFAULT NULL, modified_by_id INT DEFAULT NULL, guidelines LONGTEXT DEFAULT NULL, revert_review_status TINYINT(1) DEFAULT '0' NOT NULL, export_missing_illegible TINYINT(1) DEFAULT '0' NOT NULL, export_storage_id VARCHAR(255) DEFAULT NULL, validated DATETIME DEFAULT NULL, exported DATETIME DEFAULT NULL, name VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, synced DATETIME DEFAULT NULL, created DATETIME NOT NULL, modified DATETIME DEFAULT NULL, is_public TINYINT(1) DEFAULT '0' NOT NULL, INDEX IDX_2C5AD579166D1F9C (project_id), INDEX IDX_2C5AD579960278D7 (item_set_id), INDEX IDX_2C5AD579C69DE5E5 (validated_by_id), INDEX IDX_2C5AD579F748B80E (exported_by_id), INDEX IDX_2C5AD5797141DBAD (synced_by_id), INDEX IDX_2C5AD5797E3C61F9 (owner_id), INDEX IDX_2C5AD579B03A8386 (created_by_id), INDEX IDX_2C5AD57999049ECE (modified_by_id), UNIQUE INDEX UNIQ_2C5AD579166D1F9C5E237E06 (project_id, name), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE datascribe_item (id INT UNSIGNED AUTO_INCREMENT NOT NULL, dataset_id INT UNSIGNED NOT NULL, item_id INT NOT NULL, prioritized_by_id INT DEFAULT NULL, locked_by_id INT DEFAULT NULL, submitted_by_id INT DEFAULT NULL, reviewed_by_id INT DEFAULT NULL, synced_by_id INT DEFAULT NULL, prioritized DATETIME DEFAULT NULL, locked DATETIME DEFAULT NULL, submitted DATETIME DEFAULT NULL, reviewed DATETIME DEFAULT NULL, is_approved TINYINT(1) DEFAULT NULL, synced DATETIME DEFAULT NULL, transcriber_notes LONGTEXT DEFAULT NULL, reviewer_notes LONGTEXT DEFAULT NULL, INDEX IDX_4B14C132D47C2D1B (dataset_id), INDEX IDX_4B14C132126F525E (item_id), INDEX IDX_4B14C1324A0B323 (prioritized_by_id), INDEX IDX_4B14C1327A88E00 (locked_by_id), INDEX IDX_4B14C13279F7D87D (submitted_by_id), INDEX IDX_4B14C132FC6B21F1 (reviewed_by_id), INDEX IDX_4B14C1327141DBAD (synced_by_id), UNIQUE INDEX UNIQ_4B14C132D47C2D1B126F525E (dataset_id, item_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE datascribe_user (id INT UNSIGNED AUTO_INCREMENT NOT NULL, project_id INT UNSIGNED NOT NULL, user_id INT DEFAULT NULL, role VARCHAR(255) NOT NULL, INDEX IDX_D99C3265166D1F9C (project_id), INDEX IDX_D99C3265A76ED395 (user_id), UNIQUE INDEX UNIQ_D99C3265166D1F9CA76ED395 (project_id, user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE datascribe_record (id INT UNSIGNED AUTO_INCREMENT NOT NULL, item_id INT UNSIGNED NOT NULL, owner_id INT DEFAULT NULL, created_by_id INT DEFAULT NULL, modified_by_id INT DEFAULT NULL, needs_review TINYINT(1) DEFAULT '0' NOT NULL, needs_work TINYINT(1) DEFAULT '0' NOT NULL, position INT DEFAULT NULL, created DATETIME NOT NULL, modified DATETIME DEFAULT NULL, transcriber_notes LONGTEXT DEFAULT NULL, reviewer_notes LONGTEXT DEFAULT NULL, INDEX IDX_5628651126F525E (item_id), INDEX IDX_56286517E3C61F9 (owner_id), INDEX IDX_5628651B03A8386 (created_by_id), INDEX IDX_562865199049ECE (modified_by_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE datascribe_project (id INT UNSIGNED AUTO_INCREMENT NOT NULL, owner_id INT DEFAULT NULL, created_by_id INT DEFAULT NULL, modified_by_id INT DEFAULT NULL, name VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, created DATETIME NOT NULL, modified DATETIME DEFAULT NULL, is_public TINYINT(1) DEFAULT '0' NOT NULL, INDEX IDX_B44944477E3C61F9 (owner_id), INDEX IDX_B4494447B03A8386 (created_by_id), INDEX IDX_B449444799049ECE (modified_by_id), UNIQUE INDEX UNIQ_B44944475E237E06 (name), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE datascribe_field (id INT UNSIGNED AUTO_INCREMENT NOT NULL, dataset_id INT UNSIGNED NOT NULL, name VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, position INT NOT NULL, is_primary TINYINT(1) DEFAULT '0' NOT NULL, is_required TINYINT(1) DEFAULT '0' NOT NULL, data_type VARCHAR(255) NOT NULL, data LONGTEXT NOT NULL COMMENT '(DC2Type:json)', INDEX IDX_6979265FD47C2D1B (dataset_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
ALTER TABLE datascribe_value ADD CONSTRAINT FK_2FFB3B33443707B0 FOREIGN KEY (field_id) REFERENCES datascribe_field (id) ON DELETE CASCADE;
ALTER TABLE datascribe_value ADD CONSTRAINT FK_2FFB3B334DFD750C FOREIGN KEY (record_id) REFERENCES datascribe_record (id) ON DELETE CASCADE;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD579166D1F9C FOREIGN KEY (project_id) REFERENCES datascribe_project (id) ON DELETE CASCADE;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD579960278D7 FOREIGN KEY (item_set_id) REFERENCES item_set (id) ON DELETE SET NULL;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD579C69DE5E5 FOREIGN KEY (validated_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD579F748B80E FOREIGN KEY (exported_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD5797141DBAD FOREIGN KEY (synced_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD5797E3C61F9 FOREIGN KEY (owner_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD579B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_dataset ADD CONSTRAINT FK_2C5AD57999049ECE FOREIGN KEY (modified_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C132D47C2D1B FOREIGN KEY (dataset_id) REFERENCES datascribe_dataset (id) ON DELETE CASCADE;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C132126F525E FOREIGN KEY (item_id) REFERENCES item (id) ON DELETE CASCADE;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C1324A0B323 FOREIGN KEY (prioritized_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C1327A88E00 FOREIGN KEY (locked_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C13279F7D87D FOREIGN KEY (submitted_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C132FC6B21F1 FOREIGN KEY (reviewed_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_item ADD CONSTRAINT FK_4B14C1327141DBAD FOREIGN KEY (synced_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_user ADD CONSTRAINT FK_D99C3265166D1F9C FOREIGN KEY (project_id) REFERENCES datascribe_project (id) ON DELETE CASCADE;
ALTER TABLE datascribe_user ADD CONSTRAINT FK_D99C3265A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE;
ALTER TABLE datascribe_record ADD CONSTRAINT FK_5628651126F525E FOREIGN KEY (item_id) REFERENCES datascribe_item (id) ON DELETE CASCADE;
ALTER TABLE datascribe_record ADD CONSTRAINT FK_56286517E3C61F9 FOREIGN KEY (owner_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_record ADD CONSTRAINT FK_5628651B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_record ADD CONSTRAINT FK_562865199049ECE FOREIGN KEY (modified_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_project ADD CONSTRAINT FK_B44944477E3C61F9 FOREIGN KEY (owner_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_project ADD CONSTRAINT FK_B4494447B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_project ADD CONSTRAINT FK_B449444799049ECE FOREIGN KEY (modified_by_id) REFERENCES user (id) ON DELETE SET NULL;
ALTER TABLE datascribe_field ADD CONSTRAINT FK_6979265FD47C2D1B FOREIGN KEY (dataset_id) REFERENCES datascribe_dataset (id) ON DELETE CASCADE;
SQL;
        $conn = $services->get('Omeka\Connection');
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=0;');
        $conn->executeStatement($sql);
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=1;');
    }

    public function uninstall(ServiceLocatorInterface $services)
    {
        $conn = $services->get('Omeka\Connection');
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=0;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_user;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_value;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_record;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_item;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_field;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_dataset;');
        $conn->executeStatement('DROP TABLE IF EXISTS datascribe_project;');
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=1;');
    }

    public function upgrade($oldVersion, $newVersion, ServiceLocatorInterface $services)
    {
        $conn = $services->get('Omeka\Connection');
        if (Comparator::lessThan($oldVersion, '0.2.0')) {
            // Add the record position column and populate the records with
            // consecutive positive integers per item.
            $conn->executeStatement('
            ALTER TABLE datascribe_record
            ADD COLUMN position INT DEFAULT NULL AFTER needs_work');
            $itemResult = $conn->executeQuery('SELECT id FROM datascribe_item');
            $recordStmt = $conn->prepare('
            UPDATE datascribe_record
            SET position = (@position := @position + 1)
            WHERE item_id = ?
            ORDER BY id');
            while ($row = $itemResult->fetchAssociative()) {
                $conn->executeStatement('SET @position := 0');
                $recordStmt->bindValue(1, (int) $row['id']);
                $recordStmt->executeStatement();
            }
        }
        if (Comparator::lessThan($oldVersion, '1.0.0-beta')) {
            // Add the "revert review status" dataset configuration column.
            $conn->executeStatement("
            ALTER TABLE datascribe_dataset
            ADD COLUMN revert_review_status TINYINT(1) DEFAULT '0' NOT NULL AFTER guidelines");
        }
        if (Comparator::lessThan($oldVersion, '1.0.1')) {
            // Add the "export missing illegible" dataset configuration column.
            $conn->executeStatement("
            ALTER TABLE datascribe_dataset
            ADD COLUMN export_missing_illegible TINYINT(1) DEFAULT '0' NOT NULL AFTER revert_review_status");
        }
        if (Comparator::lessThan($oldVersion, '1.2.0')) {
            // Change "ON DELETE SET NULL" to "ON DELETE CASCADE", otherwise a
            // deleted Omeka S user can break the Datascribe user admin interface.
            $conn->executeStatement("ALTER TABLE datascribe_user DROP FOREIGN KEY FK_D99C3265A76ED395");
            $conn->executeStatement("ALTER TABLE datascribe_user ADD CONSTRAINT FK_D99C3265A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE");
        }
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager)
    {
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeProjectAdapter',
            'api.search.query',
            [$this, 'filterForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeProjectAdapter',
            'api.find.query',
            [$this, 'filterForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeDatasetAdapter',
            'api.search.query',
            [$this, 'filterForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeDatasetAdapter',
            'api.find.query',
            [$this, 'filterForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeItemAdapter',
            'api.search.query',
            [$this, 'filterItemsAndRecordsForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeItemAdapter',
            'api.find.query',
            [$this, 'filterItemsAndRecordsForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeRecordAdapter',
            'api.search.query',
            [$this, 'filterItemsAndRecordsForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Api\Adapter\DatascribeRecordAdapter',
            'api.find.query',
            [$this, 'filterItemsAndRecordsForVisibility']
        );
        $sharedEventManager->attach(
            'Datascribe\Entity\DatascribeRecord',
            'entity.persist.pre',
            [$this, 'assertCreateRecordPrivilege']
        );
        $sharedEventManager->attach(
            'Datascribe\Entity\DatascribeRecord',
            'entity.persist.pre',
            [$this, 'handleRecordPositionChange'],
            -100
        );
        $sharedEventManager->attach(
            'Datascribe\Entity\DatascribeRecord',
            'entity.update.pre',
            [$this, 'handleRecordPositionChange'],
            -100
        );
        $sharedEventManager->attach(
            'Datascribe\Entity\DatascribeRecord',
            'entity.remove.post',
            [$this, 'restoreRecordPositions'],
            -100
        );
        $controllers = [
            'Datascribe\Controller\Admin\Index',
            'Datascribe\Controller\Admin\Project',
            'Datascribe\Controller\Admin\Dataset',
            'Datascribe\Controller\Admin\DatasetRecord',
            'Datascribe\Controller\Admin\Item',
            'Datascribe\Controller\Admin\Record',
        ];
        foreach ($controllers as $controller) {
            $sharedEventManager->attach(
                $controller,
                'view.layout',
                [$this, 'appendToLayout']
            );
        }
    }

    /**
     * Add ACL rules for this module.
     */
    protected function addAclRules()
    {
        $acl = $this->getServiceLocator()->get('Omeka\Acl');

        // Every signed-in role. A visitor who is not signed in gets no access
        // to this module's pages or API resources.
        $roles = [
            Acl::ROLE_GLOBAL_ADMIN,
            Acl::ROLE_SITE_ADMIN,
            Acl::ROLE_EDITOR,
            Acl::ROLE_REVIEWER,
            Acl::ROLE_AUTHOR,
            Acl::ROLE_RESEARCHER,
        ];

        // Set controller/action privileges.
        $acl->allow(
            $roles,
            'Datascribe\Controller\Admin\Index',
            ['index']
        );
        $acl->allow(
            $roles,
            'Datascribe\Controller\Admin\Project',
            ['browse', 'show-details', 'show']
        );
        $acl->allow(
            $roles,
            'Datascribe\Controller\Admin\Dataset',
            ['browse', 'show-details', 'show']
        );
        $acl->allow(
            $roles,
            'Datascribe\Controller\Admin\Item',
            ['browse', 'show-details', 'search', 'show', 'batch-edit', 'batch-edit-all']
        );
        $acl->allow(
            $roles,
            'Datascribe\Controller\Admin\Record',
            ['browse', 'show-details', 'search', 'show', 'batch-edit', 'batch-edit-all', 'add', 'edit', 'delete']
        );

        // Set API adapter privileges.
        $acl->allow(
            $roles,
            'Datascribe\Api\Adapter\DatascribeProjectAdapter',
            [
                'search',
                'read',
                'update',
            ]
        );
        $acl->allow(
            $roles,
            'Datascribe\Api\Adapter\DatascribeDatasetAdapter',
            [
                'search',
                'read',
                'update',
                'datascribe_view_item_batch_update',
                'datascribe_view_record_batch_actions',
            ]
        );
        $acl->allow(
            $roles,
            'Datascribe\Api\Adapter\DatascribeItemAdapter',
            [
                'search',
                'read',
                'update',
                'batch_update',
                'datascribe_view_record_batch_actions',
                'datascribe_mark_item_submitted',
                'datascribe_mark_item_not_submitted',
                'datascribe_mark_item_approved',
                'datascribe_mark_item_not_reviewed',
                'datascribe_mark_item_not_approved',
                'datascribe_edit_transcriber_notes',
                'datascribe_edit_reviewer_notes',
                'datascribe_unlock_item',
                'datascribe_lock_item_to_self',
                'datascribe_lock_item_to_other',
                'datascribe_mark_item_prioritized',
                'datascribe_mark_item_not_prioritized',
                'datascribe_edit_submit_action',
                'datascribe_edit_review_action',
                'datascribe_edit_lock_action',
                'datascribe_edit_priority_action',
                'datascribe_add_record',
                'datascribe_flag_record_needs_review',
                'datascribe_flag_record_needs_work',
                'datascribe_change_record_position',
            ]
        );
        $acl->allow(
            $roles,
            'Datascribe\Api\Adapter\DatascribeRecordAdapter',
            [
                'search',
                'read',
                'create',
                'update',
                'delete',
            ]
        );

        // Set entity privileges.
        $userCanAssertion = new AssertionAggregate;
        $userCanAssertion->addAssertions([
            new ReviewerCanAssertion,
            new TranscriberCanAssertion,
        ]);
        $userCanAssertion->setMode(AssertionAggregate::MODE_AT_LEAST_ONE);
        // If an Omeka admin user is also a DataScribe project user, deny all
        // privileges specific to DataScribe items and records. Their access
        // will rely on their respective reviewer or transcriber privileges.
        $acl->deny(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
            ],
            [
                'Datascribe\Entity\DatascribeItem',
                'Datascribe\Entity\DatascribeRecord',
            ],
            null,
            new IsDatascribeUserAssertion
        );
        $acl->allow(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
                Acl::ROLE_EDITOR,
                Acl::ROLE_REVIEWER,
                Acl::ROLE_AUTHOR,
                Acl::ROLE_RESEARCHER,
            ],
            [
                'Datascribe\Entity\DatascribeProject',
                'Datascribe\Entity\DatascribeDataset',
                'Datascribe\Entity\DatascribeItem',
                'Datascribe\Entity\DatascribeRecord',
            ],
            'read'
        );
        $acl->allow(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
                Acl::ROLE_EDITOR,
                Acl::ROLE_REVIEWER,
                Acl::ROLE_AUTHOR,
                Acl::ROLE_RESEARCHER,
            ],
            'Datascribe\Entity\DatascribeDataset',
            [
                'datascribe_view_item_batch_update',
                'datascribe_view_record_batch_actions',
            ],
            new ReviewerCanAssertion
        );
        $acl->allow(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
                Acl::ROLE_EDITOR,
                Acl::ROLE_REVIEWER,
                Acl::ROLE_AUTHOR,
                Acl::ROLE_RESEARCHER,
            ],
            'Datascribe\Entity\DatascribeItem',
            [
                'batch_update',
                'datascribe_view_record_batch_actions',
                'datascribe_mark_item_approved',
                'datascribe_mark_item_not_reviewed',
                'datascribe_mark_item_not_approved',
                'datascribe_edit_reviewer_notes',
                'datascribe_lock_item_to_other',
                'datascribe_mark_item_prioritized',
                'datascribe_mark_item_not_prioritized',
                'datascribe_edit_review_action',
                'datascribe_edit_priority_action',
                'datascribe_flag_record_needs_work',
            ],
            new ReviewerCanAssertion
        );
        $acl->allow(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
                Acl::ROLE_EDITOR,
                Acl::ROLE_REVIEWER,
                Acl::ROLE_AUTHOR,
                Acl::ROLE_RESEARCHER,
            ],
            'Datascribe\Entity\DatascribeItem',
            [
                'update',
                'datascribe_mark_item_submitted',
                'datascribe_mark_item_not_submitted',
                'datascribe_edit_transcriber_notes',
                'datascribe_unlock_item',
                'datascribe_lock_item_to_self',
                'datascribe_edit_submit_action',
                'datascribe_edit_lock_action',
                'datascribe_add_record',
                'datascribe_flag_record_needs_review',
                'datascribe_change_record_position',
            ],
            $userCanAssertion
        );
        // Note that we allow general create privilege for records because we
        // rely on special handling in self::assertCreateRecordPrivilege().
        $acl->allow(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
                Acl::ROLE_EDITOR,
                Acl::ROLE_REVIEWER,
                Acl::ROLE_AUTHOR,
                Acl::ROLE_RESEARCHER,
            ],
            'Datascribe\Entity\DatascribeRecord',
            'create'
        );
        $acl->allow(
            [
                Acl::ROLE_GLOBAL_ADMIN,
                Acl::ROLE_SITE_ADMIN,
                Acl::ROLE_EDITOR,
                Acl::ROLE_REVIEWER,
                Acl::ROLE_AUTHOR,
                Acl::ROLE_RESEARCHER,
            ],
            'Datascribe\Entity\DatascribeRecord',
            [
                'update',
                'delete',
            ],
            $userCanAssertion
        );
    }

    /**
     * Filter for visibility (projects and datasets).
     *
     * @param Event $event
     */
    public function filterForVisibility(Event $event)
    {
        $qb = $event->getParam('queryBuilder');

        // Users can view projects that are public.
        $expression = $qb->expr()->eq('omeka_root.isPublic', true);

        $auth = $this->getServiceLocator()->get('Omeka\AuthenticationService');
        $acl = $this->getServiceLocator()->get('Omeka\Acl');

        if ($auth->hasIdentity()) {
            $identity = $auth->getIdentity();
            if ($acl->isAdminRole($identity->getRole())) {
                // Admin users can view all projects.
                return;
            }
            $adapter = $event->getTarget();
            if ($adapter instanceof DatascribeDatasetAdapter) {
                // Filter datasets
                $projectAlias = $adapter->createAlias();
                $qb->leftJoin('omeka_root.project', $projectAlias);
                $userAlias = $adapter->createAlias();
                $qb->leftJoin("$projectAlias.users", $userAlias);
            } elseif ($adapter instanceof DatascribeProjectAdapter) {
                // Filter projects
                $userAlias = $adapter->createAlias();
                $qb->leftJoin('omeka_root.users', $userAlias);
            } else {
                // Not a filterable adapter.
                return;
            }
            $expression = $qb->expr()->orX(
                $expression,
                // Users can view projects that they belong to.
                $qb->expr()->eq(
                    "$userAlias.user",
                    $adapter->createNamedParameter($qb, $identity)
                )
            );
        }
        $qb->andWhere($expression);
    }

    /**
     * Filter for visibility (items and records).
     *
     * Users can view an item or record when they can view its dataset: the
     * dataset is public, or they belong to the dataset's project. Admin users
     * can view all of them. This is the rule that self::filterForVisibility()
     * applies to datasets.
     *
     * The rule is added as a subquery, not as joins, so that it cannot change
     * the number of rows that the item and record browse queries return.
     *
     * @param Event $event
     */
    public function filterItemsAndRecordsForVisibility(Event $event)
    {
        $qb = $event->getParam('queryBuilder');
        $adapter = $event->getTarget();

        $auth = $this->getServiceLocator()->get('Omeka\AuthenticationService');
        $acl = $this->getServiceLocator()->get('Omeka\Acl');
        $entityManager = $this->getServiceLocator()->get('Omeka\EntityManager');

        $identity = null;
        if ($auth->hasIdentity()) {
            $identity = $auth->getIdentity();
            if ($acl->isAdminRole($identity->getRole())) {
                // Admin users can view all items and records.
                return;
            }
        }

        // Find the dataset of the item or record.
        $datasetAlias = $adapter->createAlias();
        $datasetQb = $entityManager->createQueryBuilder();
        if ($adapter instanceof DatascribeItemAdapter) {
            $datasetQb->select("$datasetAlias.id")
                ->from('Datascribe\Entity\DatascribeDataset', $datasetAlias)
                ->where("$datasetAlias = omeka_root.dataset");
        } elseif ($adapter instanceof DatascribeRecordAdapter) {
            $itemAlias = $adapter->createAlias();
            $datasetQb->select("$datasetAlias.id")
                ->from('Datascribe\Entity\DatascribeItem', $itemAlias)
                ->join("$itemAlias.dataset", $datasetAlias)
                ->where("$itemAlias = omeka_root.item");
        } else {
            // Not a filterable adapter.
            return;
        }

        // Users can view the items and records of datasets that are public.
        $expression = $qb->expr()->eq("$datasetAlias.isPublic", true);
        if ($identity) {
            // Users can view the items and records of projects that they
            // belong to.
            $userAlias = $adapter->createAlias();
            $userQb = $entityManager->createQueryBuilder();
            $userQb->select("$userAlias.id")
                ->from('Datascribe\Entity\DatascribeUser', $userAlias)
                ->where("$userAlias.project = $datasetAlias.project")
                ->andWhere($qb->expr()->eq(
                    "$userAlias.user",
                    $adapter->createNamedParameter($qb, $identity)
                ));
            $expression = $qb->expr()->orX(
                $expression,
                $qb->expr()->exists($userQb->getDQL())
            );
        }
        $datasetQb->andWhere($expression);
        $qb->andWhere($qb->expr()->exists($datasetQb->getDQL()));
    }

    /**
     * Assert that the current user has permission to create a DataScribe record.
     *
     * Asserting create privilege for a record is a special case that cannot be
     * done using the ACL becuase the ACL checks permissions before the record
     * is hydrated, so there would be no way for the existing ACL assertions to
     * tell if the current user has permissions to transcribe the project.
     *
     * @throws PermissionDeniedException
     * @param Event $event
     */
    public function assertCreateRecordPrivilege(Event $event)
    {
        $services = $this->getServiceLocator();
        $user = $services->get('Omeka\AuthenticationService')->getIdentity();
        $userIsAdmin = in_array($user->getRole(), [Acl::ROLE_GLOBAL_ADMIN, Acl::ROLE_SITE_ADMIN]);
        $errorMessage = 'Permission denied for the current user to create the Datascribe\Entity\DatascribeRecord resource.';

        $record = $event->getTarget();
        $item = $record->getItem();
        $dataset = $item->getDataset();
        $project = $dataset->getProject();

        $projectUser = $project->getUsers()->get($user->getId());
        if ($projectUser) {
            if (DatascribeUser::ROLE_TRANSCRIBER === $projectUser->getRole()) {
                // - The item must be locked to the transcriber
                // - AND the item must not be approved
                $itemIsNotLockedByUser = ($user !== $item->getLockedBy());
                $itemIsApproved = (true === $item->getIsApproved());
                if ($itemIsNotLockedByUser || $itemIsApproved) {
                    throw new PermissionDeniedException($errorMessage);
                }
            }
        } elseif (!$userIsAdmin) {
            // The user is not assigned to this project and is not an admin.
            throw new PermissionDeniedException($errorMessage);
        }
    }

    /**
     * Handle a position change before persisting or updating a record.
     *
     * This assures that an item's record positions remain as consecutive
     * positive integers (1,2,3,...).
     *
     * This could be done in the record adapter, but given that it will likely
     * affect the state of other records, it's safer to do at the last possible
     * moment (note the low priority on attach()). Otherwise, a permission error
     * or some other error could happen after the state changes.
     *
     * @param Event $event
     */
    public function handleRecordPositionChange(Event $event)
    {
        $services = $this->getServiceLocator();
        $conn = $services->get('Omeka\Connection');
        $record = $event->getTarget();
        $item = $record->getItem();
        $positionChange = $record->getPositionChange();

        // Get the original position. Return if no position change is needed or
        // if no adjustments to the positions of the surrounding records need to
        // be made.
        if ($record->getId()) {
            // This is an existing record.
            if (null === $positionChange) {
                // An existing record keeps its current position by default.
                return;
            }
            if ($record->getId() === $positionChange['record_id']) {
                // An existing record cannot be before or after itself.
                return;
            }
            $originalPosition = $record->getPosition();
        } else {
            // This is a new record.
            $sql = '
            SELECT MAX(position) AS max_position
            FROM datascribe_record
            WHERE item_id = ?';
            $maxPosition = (int) $conn->fetchOne($sql, [$item->getId()]);
            if (null === $positionChange) {
                // A new record has the maximum position by default.
                $record->setPosition($maxPosition + 1);
                return;
            }
            $originalPosition = $maxPosition + 1;
        }

        // Get the reference position.
        $sql = 'SELECT position FROM datascribe_record WHERE id = ?';
        $referencePosition = (int) $conn->fetchOne($sql, [$positionChange['record_id']]);

        // Set the new position and make adjustments to the positions of the
        // surrounding records to maintain consecutive order.
        if ('before' === $positionChange['direction']) {
            if ($originalPosition < $referencePosition) {
                // Starting at the original position number, increment from
                // where the position is greater than the original position to
                // where the position is less than the reference position, then
                // set the new position to one less than the reference position.
                $conn->executeStatement(sprintf('SET @position := %d', $originalPosition - 1));
                $sql = '
                UPDATE datascribe_record
                SET position = (@position := @position + 1)
                WHERE item_id = ?
                AND position > ?
                AND position < ?
                ORDER BY position ASC';
                $conn->executeStatement($sql, [$item->getId(), $originalPosition, $referencePosition]);
                $record->setPosition($referencePosition - 1);
            }
            if ($originalPosition > $referencePosition) {
                // Starting at one more than the reference position number,
                // increment from where the position is greater than or equal to
                // the reference position to where the position is less than the
                // original position, then set the new position to the reference
                // position.
                $conn->executeStatement(sprintf('SET @position := %d', $referencePosition));
                $sql = '
                UPDATE datascribe_record
                SET position = (@position := @position + 1)
                WHERE item_id = ?
                AND position >= ?
                AND position < ?
                ORDER BY position ASC';
                $conn->executeStatement($sql, [$item->getId(), $referencePosition, $originalPosition]);
                $record->setPosition($referencePosition);
            }
        }
        if ('after' === $positionChange['direction']) {
            if ($originalPosition < $referencePosition) {
                // Starting at one less than the original position, increment
                // from where the position is greater than the original position
                // to where the position is less than or equal to the reference
                // position, then set the new position to the reference position.
                $conn->executeStatement(sprintf('SET @position := %d', $originalPosition - 1));
                $sql = '
                UPDATE datascribe_record
                SET position = (@position := @position + 1)
                WHERE item_id = ?
                AND position > ?
                AND position <= ?
                ORDER BY position ASC';
                $conn->executeStatement($sql, [$item->getId(), $originalPosition, $referencePosition]);
                $record->setPosition($referencePosition);
            }
            if ($originalPosition > $referencePosition) {
                // Starting at the reference position, increment from where the
                // position is greater than the reference position to where the
                // position is less than the original position, then set the new
                // position to one more than the reference position.
                $conn->executeStatement(sprintf('SET @position := %d', $referencePosition + 1));
                $sql = '
                UPDATE datascribe_record
                SET position = (@position := @position + 1)
                WHERE item_id = ?
                AND position > ?
                AND position < ?
                ORDER BY position ASC';
                $conn->executeStatement($sql, [$item->getId(), $referencePosition, $originalPosition]);
                $record->setPosition($referencePosition + 1);
            }
        }
    }

    /**
     * Restore consecutive (1,2,3,...) record position for an item.
     *
     * Note that this does not reset the positions to their default state
     * (ordered by record ID), rather it restores positions after a gap in
     * position is made (typically when a record is deleted).
     *
     * @param Event $event
     */
    public function restoreRecordPositions(Event $event)
    {
        $services = $this->getServiceLocator();
        $conn = $services->get('Omeka\Connection');
        $item = $event->getTarget()->getItem();

        $conn->executeStatement(sprintf('SET @position := %d', 0));
        $sql = '
        UPDATE datascribe_record
        SET position = (@position := @position + 1)
        WHERE item_id = ?
        ORDER BY position ASC';
        $conn->executeStatement($sql, [$item->getId()]);
    }

    /**
     * Append stylesheets and scripts to all DataScribe pages.
     *
     * @param Event $event
     */
    public function appendToLayout(Event $event)
    {
        $view = $event->getTarget();
        $view->headLink()->appendStylesheet($view->assetUrl('css/admin.css', 'Datascribe'));
        $view->headScript()->prependFile($view->assetUrl('js/datascribe.js', 'Datascribe'));
        $view->headScript()->appendFile($view->assetUrl('js/admin.js', 'Datascribe'));
    }
}
