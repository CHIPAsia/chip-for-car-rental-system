<?php
namespace FleetManagement\Models\Chip;
use FleetManagement\Models\AbstractTable;
use FleetManagement\Models\Configuration\ConfigurationInterface;
use FleetManagement\Models\Language\LanguageInterface;
use FleetManagement\Models\TableInterface;
use FleetManagement\Models\Validation\StaticValidator;

final class ChipPaymentsTable extends AbstractTable implements TableInterface
{
    /**
     * @param ConfigurationInterface $paramConf
     * @param LanguageInterface $paramLang
     * @param int $paramBlogId
     */
    public function __construct(ConfigurationInterface &$paramConf, LanguageInterface &$paramLang, $paramBlogId)
    {
        parent::__construct($paramConf, $paramLang, $paramConf->getPrefix(), "chip_payments", $paramBlogId);
    }

    /**
     * @return bool
     */
    public function create()
    {
        $validTablePrefix = esc_sql(sanitize_text_field($this->tablePrefix)); // for sql queries only
        $validTableName = esc_sql(sanitize_text_field($this->tableName)); // for sql queries only

        // Make sure we allow units booked to be SIGNED and UNSIGNED, because of possible value -1, which stands for ALL
        $sqlQuery = "CREATE TABLE `{$validTablePrefix}{$validTableName}` (
          `id` BIGINT unsigned AUTO_INCREMENT PRIMARY KEY,
          `purchase_slug` varchar(50) NOT NULL,
          `purchase_reference` varchar(50) NOT NULL,
          `purchase_amount` bigint(20) NULL DEFAULT NULL,
          `purchase_currency` varchar(10) NULL DEFAULT NULL,
          `blog_id` int(11) unsigned NOT NULL DEFAULT '0',
          KEY `purchase_slug` (`purchase_slug`),
          KEY `purchase_reference` (`purchase_reference`),
          KEY `blog_id` (`blog_id`)
        ) ENGINE=InnoDB {$this->conf->getInternalWPDB()->get_charset_collate()};";

        $created = $this->executeQuery($sqlQuery);

        return $created;
    }

    /**
     * Add the expected amount/currency columns to an existing table.
     *
     * @return bool true when both columns are present after the call.
     */
    public function add_amount_columns()
    {
        $validTablePrefix = esc_sql(sanitize_text_field($this->tablePrefix)); // for sql queries only
        $validTableName = esc_sql(sanitize_text_field($this->tableName)); // for sql queries only
        $validTable = "`{$validTablePrefix}{$validTableName}`";
        $wpdb = $this->conf->getInternalWPDB();

        $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$validTable}" );

        if ( ! in_array( 'purchase_amount', $columns, true ) ) {
            $this->executeQuery( "ALTER TABLE {$validTable} ADD COLUMN `purchase_amount` bigint(20) NULL DEFAULT NULL" );
        }

        if ( ! in_array( 'purchase_currency', $columns, true ) ) {
            $this->executeQuery( "ALTER TABLE {$validTable} ADD COLUMN `purchase_currency` varchar(10) NULL DEFAULT NULL" );
        }

        $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$validTable}" );

        return in_array( 'purchase_amount', $columns, true ) && in_array( 'purchase_currency', $columns, true );
    }

    /**
     * @return bool
     */
    public function drop()
    {
        $validTablePrefix = esc_sql(sanitize_text_field($this->tablePrefix)); // for sql queries only
        $validTableName = esc_sql(sanitize_text_field($this->tableName)); // for sql queries only
        $sqlQuery = "DROP TABLE IF EXISTS `{$validTablePrefix}{$validTableName}`;";

        $dropped = $this->executeQuery($sqlQuery);

        return $dropped;
    }

    /**
     * @return bool
     */
    public function deleteContent()
    {
        $validTablePrefix = esc_sql(sanitize_text_field($this->tablePrefix)); // for sql queries only
        $validTableName = esc_sql(sanitize_text_field($this->tableName)); // for sql queries only
        $validBlogId = StaticValidator::getValidPositiveInteger($this->blogId);
        $sqlQuery = "DELETE FROM `{$validTablePrefix}{$validTableName}`
            WHERE blog_id='{$validBlogId}'";

        $deleted = $this->executeQuery($sqlQuery);

        return $deleted;
    }

    public function getTableName() {
      $validTablePrefix = esc_sql(sanitize_text_field($this->tablePrefix)); // for sql queries only
      $validTableName = esc_sql(sanitize_text_field($this->tableName)); // for sql queries only

      return $validTablePrefix.$validTableName;
    }
}