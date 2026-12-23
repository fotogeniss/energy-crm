<?php

/**
 * Every migration, in the order they must run.
 *
 * Append only. Reordering or renaming an entry that has shipped will make live
 * sites either re-run a change or skip one, because the id is the only record
 * that something already happened.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema;

use EnergyCRM\Persistence\Schema\Migrations\ActivateProtergiaGasSure2;
use EnergyCRM\Persistence\Schema\Migrations\ActivateProtergiaHomePicasso;
use EnergyCRM\Persistence\Schema\Migrations\AddComboEnergyContactColumns;
use EnergyCRM\Persistence\Schema\Migrations\AddComboMobileContactColumns;
use EnergyCRM\Persistence\Schema\Migrations\AddContractAddresses;
use EnergyCRM\Persistence\Schema\Migrations\AddContractListIndexes;
use EnergyCRM\Persistence\Schema\Migrations\AddCustomerAfmIndex;
use EnergyCRM\Persistence\Schema\Migrations\AddCustomerContactPhoneColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddCustomerPhoneIndex;
use EnergyCRM\Persistence\Schema\Migrations\AddDeiG22G23;
use EnergyCRM\Persistence\Schema\Migrations\AddDeiGasBenefit;
use EnergyCRM\Persistence\Schema\Migrations\AddEventReasonColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddEventStatusIndex;
use EnergyCRM\Persistence\Schema\Migrations\AddFileExpiryColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddFileKindSourceColumns;
use EnergyCRM\Persistence\Schema\Migrations\AddFileUploadedViaColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddForeignKeys;
use EnergyCRM\Persistence\Schema\Migrations\AddGuaranteeRuleForeignKeys;
use EnergyCRM\Persistence\Schema\Migrations\AddIntakeColumns;
use EnergyCRM\Persistence\Schema\Migrations\AddPayoutAmountColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddProgramCodeColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddProgramExitFees;
use EnergyCRM\Persistence\Schema\Migrations\AddProgramPricingColumns;
use EnergyCRM\Persistence\Schema\Migrations\AddProtergiaE1Sure24m;
use EnergyCRM\Persistence\Schema\Migrations\AddProviderRefColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddProviderStatusMapColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddSiteIntakeColumns;
use EnergyCRM\Persistence\Schema\Migrations\AddSupplyNumberIndex;
use EnergyCRM\Persistence\Schema\Migrations\AddTaskKindColumn;
use EnergyCRM\Persistence\Schema\Migrations\AddVoltonBlueNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\AddVoltonYellowNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\AddTrackKeyColumn;
use EnergyCRM\Persistence\Schema\Migrations\CreateCustomerEventsTable;
use EnergyCRM\Persistence\Schema\Migrations\CreateCustomerNotesTable;
use EnergyCRM\Persistence\Schema\Migrations\CreateRequestKeysTable;
use EnergyCRM\Persistence\Schema\Migrations\CreateTargetsTable;
use EnergyCRM\Persistence\Schema\Migrations\CreateTicketTables;
use EnergyCRM\Persistence\Schema\Migrations\DedupeProgramsByCode;
use EnergyCRM\Persistence\Schema\Migrations\DropIbanFromExtras;
use EnergyCRM\Persistence\Schema\Migrations\EnsureInnoDb;
use EnergyCRM\Persistence\Schema\Migrations\EnsureLegacyColumns;
use EnergyCRM\Persistence\Schema\Migrations\FixProviderEnergyTypes;
use EnergyCRM\Persistence\Schema\Migrations\MarkProtergiaPicassoFixed;
use EnergyCRM\Persistence\Schema\Migrations\MigrateStatusVocabulary;
use EnergyCRM\Persistence\Schema\Migrations\MigrateStatusesToPaperLists;
use EnergyCRM\Persistence\Schema\Migrations\MoveMeterAddressOutOfExtras;
use EnergyCRM\Persistence\Schema\Migrations\MoveSlaEscalationToTaskKind;
use EnergyCRM\Persistence\Schema\Migrations\PauseProtergiaAwaitingSheets;
use EnergyCRM\Persistence\Schema\Migrations\PauseProtergiaHomeAwaitingSheets;
use EnergyCRM\Persistence\Schema\Migrations\PriceVoltonBlueFlat24mHome;
use EnergyCRM\Persistence\Schema\Migrations\PurgeOrphanFiles;
use EnergyCRM\Persistence\Schema\Migrations\RefreshDeiCatalogueNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedDeiFiber;
use EnergyCRM\Persistence\Schema\Migrations\SeedHeronPlans;
use EnergyCRM\Persistence\Schema\Migrations\RehashCustomerPhone;
use EnergyCRM\Persistence\Schema\Migrations\RevokeApplicationPasswords;
use EnergyCRM\Persistence\Schema\Migrations\ReplaceProtergiaNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\RepriceProtergiaPicasso;
use EnergyCRM\Persistence\Schema\Migrations\RetargetContractListIndexToUpdatedAt;
use EnergyCRM\Persistence\Schema\Migrations\RetireProtergiaBizNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedDeiCatalogue2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedMobilePrograms;
use EnergyCRM\Persistence\Schema\Migrations\SeedOrizonPlans;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaBizCatalogue2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaBizPlans;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaCatalogue2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaGasPlans;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaHomePlans;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaPicasso;
use EnergyCRM\Persistence\Schema\Migrations\SeedProtergiaPrices2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedProviderGrants;
use EnergyCRM\Persistence\Schema\Migrations\SeedVoltonPlans;
use EnergyCRM\Persistence\Schema\Migrations\SetProtergiaColoursFromForms;
use EnergyCRM\Persistence\Schema\Migrations\UpdateHeronDecember2026;
use EnergyCRM\Persistence\Schema\Migrations\UpdateVoltonBlueHomeNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\WidenCustomerPhoneColumn;
use EnergyCRM\Persistence\Schema\Migrations\WidenEncryptedColumns;

final class MigrationList
{
    private function __construct()
    {
    }

    /** @return list<Migration> */
    public static function all(): array
    {
        return [
            new EnsureLegacyColumns(),
            new PurgeOrphanFiles(),
            new EnsureInnoDb(),
            new AddForeignKeys(),
            new AddContractAddresses(),
            new MoveMeterAddressOutOfExtras(),
            new AddContractListIndexes(),
            new FixProviderEnergyTypes(),
            new SeedMobilePrograms(),
            new AddCustomerAfmIndex(),
            new WidenEncryptedColumns(),
            new AddProgramCodeColumn(),
            new SeedOrizonPlans(),
            new SeedProtergiaHomePlans(),
            new DropIbanFromExtras(),
            new AddPayoutAmountColumn(),
            new AddTrackKeyColumn(),
            new AddEventStatusIndex(),
            new WidenCustomerPhoneColumn(),
            new AddCustomerPhoneIndex(),
            new AddIntakeColumns(),
            new AddProviderStatusMapColumn(),
            new AddSupplyNumberIndex(),
            new AddProviderRefColumn(),
            new RetargetContractListIndexToUpdatedAt(),
            new AddFileExpiryColumn(),
            new AddGuaranteeRuleForeignKeys(),
            new SeedVoltonPlans(),
            new DedupeProgramsByCode(),
            new AddComboEnergyContactColumns(),
            new AddFileKindSourceColumns(),
            new AddComboMobileContactColumns(),
            new AddCustomerContactPhoneColumn(),
            new CreateCustomerNotesTable(),
            new CreateCustomerEventsTable(),
            new MigrateStatusVocabulary(),
            new CreateRequestKeysTable(),
            new SeedProviderGrants(),
            new SeedProtergiaBizPlans(),
            new SeedProtergiaGasPlans(),
            new MigrateStatusesToPaperLists(),
            new SeedProtergiaCatalogue2026(),
            new SeedProtergiaPicasso(),
            new AddSiteIntakeColumns(),
            new SeedProtergiaBizCatalogue2026(),
            new PauseProtergiaAwaitingSheets(),
            new PauseProtergiaHomeAwaitingSheets(),
            new AddProgramPricingColumns(),
            new SeedProtergiaPrices2026(),
            new AddProgramExitFees(),
            new RepriceProtergiaPicasso(),
            new ActivateProtergiaGasSure2(),
            new CreateTicketTables(),
            new AddEventReasonColumn(),
            new AddTaskKindColumn(),
            new CreateTargetsTable(),
            new ActivateProtergiaHomePicasso(),
            new MarkProtergiaPicassoFixed(),
            new ReplaceProtergiaNovember2026(),
            new MoveSlaEscalationToTaskKind(),
            new SetProtergiaColoursFromForms(),
            new RetireProtergiaBizNovember2026(),
            new SeedDeiCatalogue2026(),
            new RefreshDeiCatalogueNovember2026(),
            new RevokeApplicationPasswords(),
            new RehashCustomerPhone(),
            new AddFileUploadedViaColumn(),
            new AddVoltonYellowNovember2026(),
            new AddVoltonBlueNovember2026(),
            new UpdateVoltonBlueHomeNovember2026(),
            new PriceVoltonBlueFlat24mHome(),
            new SeedDeiFiber(),
            new SeedHeronPlans(),
            new AddDeiGasBenefit(),
            new AddDeiG22G23(),
            new UpdateHeronDecember2026(),
            new AddProtergiaE1Sure24m(),
        ];
    }
}
