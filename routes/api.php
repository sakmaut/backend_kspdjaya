<?php

use App\Http\Controllers\API\{
    AdminFeeController,
    AuthController,
    BpkbController,
    BpkbTransactionController,
    BranchController,
    CollateralController,
    CrAppilcationController,
    CrSurveyController,
    CustomerController,
    DetailProfileController,
    MasterMenuController,
    PaymentController,
    TaksasiController,
    UserAccessMenuController,
    UsersController,
    CrBlacklistController,
    CrSurveyVisumController,
    HrPositionController,
    ListBanController,
    LogPrintController,
    OrderResourcesController,
    PelunasanController,
    PhoneBookController,
    ReportController,
    TaskPusher,
    UploadFileController,
    Wilayah
};
use App\Http\Controllers\Payment\Controller\C_PokokSebagian;
use App\Http\Controllers\Payment\ResetPrintKwitansi\ResetPrintKwitansiController;
use App\Http\Controllers\Pembayaran;
use App\Http\Controllers\Ticketing\TicketingController;
use App\Http\Controllers\Ticketing\TicketingMessages\TicketingMessagesController;
use App\Http\Controllers\Welcome;
use App\Http\Credit\Blacklist\BlacklistController;
use App\Http\Credit\BungaMenurunFee\Controller\C_BungaMenurunFee;
use App\Http\Credit\Credit\C_Credit;
use App\Http\Credit\Tagihan\Controller\C_Tagihan;
use App\Http\Credit\TagihanDocument\Controller\C_TagihanDocument;
use App\Http\Master\MsRateRanges\C_MsRateRanges;
use App\Http\Master\TrxTransaksi\C_TrxTransaksi;
use App\Http\PaymentV2\BungaMenurun\C_BungaMenurunV2;
use App\Http\PaymentV2\Payment\C_PaymentV2;
use App\Http\PaymentV2\Pelunasan\C_PelunasanV2;
use App\Http\Report\Listban\C_Listban;
use App\Http\Report\StrukturCredit\C_StrukturCredit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Root API Status
Route::get('/', fn () => response()->json([
    'status' => 'ok',
    'service' => config('app.name'),
]));

//Login Authenticate
Route::post('auth/login', [AuthController::class, 'login'])->middleware(['time.access'])->name('login');
Route::get('auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

Route::get('welcome', [Welcome::class, 'index']);
// Route::get('jobArrears', [Welcome::class, 'job']);
// Route::post('botpel', [PelunasanController2::class, 'getDetail']);
// Route::post('propel', [PelunasanController2::class, 'propel']);

Route::post('pembayarans', [Pembayaran::class, 'store']);
Route::get('closed/{loan}', [Welcome::class, 'closed']);

//Wilayah
Route::get('provinsi', [Wilayah::class, 'provinsi']);
Route::get('kota', [Wilayah::class, 'kota']);
Route::get('kecamatan', [Wilayah::class, 'kecamatan']);
Route::get('kelurahan', [Wilayah::class, 'kelurahan']);
Route::get('kode_pos', [Wilayah::class, 'kode_pos']);
Route::post('cancels', [C_PokokSebagian::class, 'cancel']);

Route::middleware(['auth:sanctum', 'time.access'])->group(function () {
    Route::resource('users', UsersController::class)->only(['index']);
    // Route Group Master Menu
    Route::get('fpk_kapos', [CrAppilcationController::class, 'showKapos']);
    Route::get('fpk_ho', [CrAppilcationController::class, 'showHo']);
    Route::resource('menu', MasterMenuController::class);
    Route::get('menu-sub-list', [MasterMenuController::class, 'menuSubList']);
    Route::get('find-menu-by-id/{menuId}', [MasterMenuController::class, 'FindMenuById']);
    Route::post('update-status-menu-by-id', [MasterMenuController::class, 'UpdateStatusMenuById']);
    Route::resource('user_access_menu', UserAccessMenuController::class);

    // Route::resource('cr_application', CrAppilcationController::class)->only(['index']);
    Route::get('kunjungan_admin', [CrAppilcationController::class, 'ShowOrders']);

    // Route Group Users
    Route::resource('users', UsersController::class)->except(['index']);
    Route::post('users_multiple', [UsersController::class, 'storeArray']);
    Route::post('image_upload_employee', [UsersController::class, 'uploadImage']);

    // Route Group Branch
    Route::resource('cabang', BranchController::class);
    Route::get('collateral_count', [BpkbController::class, 'countAll']);

    // Route Group Cr Application
    Route::resource('cr_application', CrAppilcationController::class);
    Route::post('application_approval_kapos', [CrAppilcationController::class, 'approvalKapos']);
    Route::post('application_approval_ho', [CrAppilcationController::class, 'approvalHo']);
    Route::post('cr_application_generate', [CrAppilcationController::class, 'generateUuidFPK']);

    // Route Group Cr Prospek (Kunjungan)
    Route::resource('kunjungan', CrSurveyController::class);
    Route::post('image_upload_prospect', [CrSurveyController::class, 'uploadImage']);
    Route::post('image_upload_multiple', [CrSurveyController::class, 'imageMultiple']);
    Route::delete('image_deleted/{id}', [CrSurveyController::class, 'destroyImage']);

    // Detail Profile
    Route::get('me', [DetailProfileController::class, 'index']);
    Route::post('image_upload_personal', [DetailProfileController::class, 'multipleUpload+']);

    // Credit
    Route::post('pk', [C_Credit::class, 'index']);
    Route::post('pk_cancel', [C_Credit::class, 'pkCancel']);
    Route::get('pk_cancel_list', [C_Credit::class, 'pkCancelList']);
    Route::post('CreditCancel', [C_Credit::class, 'CreditCancel']);
    Route::resource('admin_fee', AdminFeeController::class);
    Route::post('get_product', [AdminFeeController::class, 'GetProductByPlafond']);
    Route::post('fee', [AdminFeeController::class, 'fee']);

    // Route::resource('taksasi', TaksasiController::class)->except(['index']);
    Route::resource('taksasi', TaksasiController::class);
    Route::get('taksasi_brand', [TaksasiController::class, 'brandList']);
    Route::post('taksasi_code_model', [TaksasiController::class, 'codeModelList']);
    Route::post('taksasi_year', [TaksasiController::class, 'year']);
    Route::post('taksasi_price', [TaksasiController::class, 'price']);
    Route::post('taksasi_dump', [TaksasiController::class, 'updateAll']);
    Route::post('taksasi_update', [TaksasiController::class, 'updateAllChangeData']);
    Route::get('taksasi_download', [TaksasiController::class, 'download']);

    Route::resource('customer', CustomerController::class);
    Route::get('customers', [CustomerController::class, 'allCustomer']);
    Route::post('search_customer', [CustomerController::class, 'SearchCustInstallment']);
    Route::post('search_customer_pelunasan', [CustomerController::class, 'SearchCustSettelment']);
    Route::post('search_customer_bunga_menurun', [CustomerController::class, 'SearchCustReducingBalance']);
    Route::post('check_ro', [CustomerController::class, 'cekRO']);
    Route::post('kontrak_fasilitas', [CustomerController::class, 'fasilitas']);
    Route::post('struktur_kredit', [CustomerController::class, 'creditStruktur']);

    // === LEGACY PAYMENT ROUTES (backup, tinggal uncomment untuk rollback) ===
    // Route::resource('payment', PaymentController::class);
    // Route::post('payment_attachment', [PaymentController::class, 'upload']);
    // Route::post('payment_approval', [PaymentController::class, 'approval']);
    // Route::post('payment_cancel', [PaymentController::class, 'cancel']);
    // Route::get('payment_cancel_list', [PaymentController::class, 'cancelList']);
    // Route::post('pelunasan', [PelunasanController::class, 'checkCredit']);
    // Route::post('payment_pelunasan', [PelunasanController::class, 'processPayment']);
    // Route::get('list_pelunasan', [PelunasanController::class, 'index']);
    // Route::post('data_pokok_sebagian', [C_PokokSebagian::class, 'index']);
    // Route::post('payment_bunga_menurun', [C_PokokSebagian::class, 'proccessPayment']);

    // === V2 PAYMENT ROUTES ===
    // Route::get('payment', [PaymentController::class, 'index']);
    Route::get('payment', [C_PaymentV2::class, 'index']);
    Route::get('pending_payment', [C_PaymentV2::class, 'ListPendingPayment']);
    Route::get('payment/{payment}', [PaymentController::class, 'show']);
    Route::post('payment', [C_PaymentV2::class, 'store']);
    Route::post('payment_attachment', [PaymentController::class, 'upload']);
    Route::post('payment_approval', [C_PaymentV2::class, 'approval']);
    Route::post('payment_cancel', [C_PaymentV2::class, 'cancel']);
    Route::get('payment_cancel_list', [C_PaymentV2::class, 'cancelList']);

    Route::post('pelunasan', [C_PelunasanV2::class, 'checkCredit']);
    Route::post('payment_pelunasan', [C_PelunasanV2::class, 'processPayment']);
    Route::get('list_pelunasan', [PelunasanController::class, 'index']);

    //Pembayaran Pokok Sebagian (Bunga Menurun V2)
    Route::post('payment_bunga_menurun', [C_BungaMenurunV2::class, 'proccessPayment']);

    //Blacklist
    Route::resource('blacklist', CrBlacklistController::class);
    Route::post('blacklist_detail', [CrBlacklistController::class, 'check']);

    Route::resource('CrBlacklist', BlacklistController::class);

    Route::resource('jaminan', BpkbController::class);
    Route::resource('jaminan_transaction', BpkbTransactionController::class);
    Route::post('jaminan_transaction_permintaan', [BpkbTransactionController::class, 'jaminan_transaction_permintaan']);
    Route::post('jaminan_approval', [BpkbTransactionController::class, 'approval']);
    Route::post('update_jaminan_transaction', [BpkbTransactionController::class, 'update_status']);
    Route::get('jaminan_list_approval', [BpkbTransactionController::class, 'listApproval']);
    Route::get('forpostjaminan', [BpkbController::class, 'forpostjaminan']);
    Route::get('forgetjaminan', [BpkbController::class, 'forgetjaminan']);
    Route::post('change_password', [UsersController::class, 'changePassword']);
    Route::post('reset_password', [UsersController::class, 'resetPassword']);

    Route::resource('position', HrPositionController::class);
    Route::post('checkCollateral', [C_Credit::class, 'checkCollateral']);

    Route::post('arus_kas', [ListBanController::class, 'index']);
    Route::post('listBan', [ListBanController::class, 'listBan']);

    //Task
    Route::resource('task_pusher', TaskPusher::class);

    //Report
    Route::get('creditReport/{id}', [ReportController::class, 'pinjaman']);
    // Route::get('strukturCredit/{id}', [ReportController::class, 'strukturCredit']);
    Route::get('strukturCredit/{id}', [C_StrukturCredit::class, 'show']);
    Route::get('customerReport/{id}', [ReportController::class, 'debitur']);
    Route::get('collateralReport/{id}', [ReportController::class, 'jaminan']);
    Route::get('paymentReport/{id}', [ReportController::class, 'pembayaran']);
    Route::get('arrearsReport/{id}', [ReportController::class, 'tunggakkan']);
    Route::get('collateral_report', [ReportController::class, 'collateralAllReport']);
    Route::get('phonebookReport', [ReportController::class, 'phonebookReport']);
    Route::post('credit_jtempo', [ReportController::class, 'kreditJatuhTempo']);
    Route::get('surveyReport', [ReportController::class, 'surveyReport']);
    Route::post('LkbhReport', [ReportController::class, 'LkbhReports']);
    Route::post('LkbhReport/download', [ReportController::class, 'LkbhReportsDownload']);
    Route::post('VisitReports', [ReportController::class, 'VisitReports']);
    Route::post('FasilitasLunasReport', [ReportController::class, 'FasilitasLunasReport']);

    Route::resource('collateral', CollateralController::class);
    Route::get('collateral_approval_list', [CollateralController::class, 'collateralApprovalList']);
    Route::post('collateral_approval', [CollateralController::class, 'collateralApproval']);
    Route::post('collateral_status', [CollateralController::class, 'collateral_status']);
    Route::post('collateral_attachment', [CollateralController::class, 'uploadImage']);
    Route::post('collateral_attachment_rilis', [CollateralController::class, 'uploadImageRelease']);
    Route::post('inquiryList', [ReportController::class, 'InquiryList']);
    Route::post('CancelCreditList', [ReportController::class, 'CancelCredit']);
    Route::resource('log_print', LogPrintController::class);

    // Route::post('listBanTest', [ListBanController::class, 'listBanTest']);

    Route::post('lap_pembayaran', [ReportController::class, 'lapPembayaran']);
    Route::get('tokenCheckValidation', [AuthController::class, 'tokenCheckValidation']);

    Route::resource('phone_book', PhoneBookController::class);
    Route::get('check_order_document', [CrAppilcationController::class, 'check_order_document']);

    //Tagihan
    Route::resource('tagihan', C_Tagihan::class);
    Route::resource('upload_tagihan_document', C_TagihanDocument::class);
    Route::get('list_tagihan_collector',  [C_Tagihan::class, 'list_tagihan_collector']);
    Route::get('list_tagihan_collector/detail/{id}',  [C_Tagihan::class, 'list_tagihan_collector_detail']);
    Route::get('cl_deploy_list',  [C_Tagihan::class, 'cl_deploy_list']);
    Route::post('cl_deploy_update/{id}',  [C_Tagihan::class, 'cl_deploy_update']);
    Route::post('cl_deploy_delete/{id}',  [C_Tagihan::class, 'cl_deploy_delete']);
    Route::get('cl_deploy_by_pic/{id}',  [C_Tagihan::class, 'cl_deploy_by_pic']);
    Route::patch('cl_deploy_update/bulk', [C_Tagihan::class, 'updateBatch']);
    Route::delete('cl_deploy_delete/bulk', [C_Tagihan::class, 'deleteBatch']);

    Route::post('cl_lkp_add',  [C_Tagihan::class, 'cl_lkp_add']);
    Route::post('cl_lkp_edit',  [C_Tagihan::class, 'cl_lkp_edit']);
    Route::get('cl_lkp_list',  [C_Tagihan::class, 'cl_lkp_list']);
    Route::get('cl_lkp_detail/{id}',  [C_Tagihan::class, 'cl_lkp_detail']);
    Route::get('cl_logs/{id}',  [C_Tagihan::class, 'cl_logs']);

    Route::post('cl_survey_add',  [C_Tagihan::class, 'cl_survey_add']);
    Route::get('cl_survey_detail/{id}',  [C_Tagihan::class, 'cl_survey_detail']);
    Route::post('cl_survey_upload',  [C_Tagihan::class, 'cl_survey_upload']);

    Route::post('sp1',  [ListBanController::class, 'sp1']);
    Route::post('sp2',  [ListBanController::class, 'sp2']);
    Route::post('sp3',  [ListBanController::class, 'sp3']);
    Route::post('sp4',  [ListBanController::class, 'sp4']);
    Route::post('listBanTest', [ListBanController::class, 'listBanTest']);
    Route::post('listBanV2', [C_Listban::class, 'index']);
    Route::post('listBanV2/sync', [C_Listban::class, 'sync']);

    Route::resource('order_resources', OrderResourcesController::class);
    Route::post('order_resources_status', [OrderResourcesController::class, 'statusUpdate']);

    Route::resource('ticketing', TicketingController::class);
    Route::resource('ticketing_messages', TicketingMessagesController::class);
    Route::post('ticketing_closed', [TicketingController::class, 'UpdateToClosedTicket']);
    
    Route::resource('uploads', UploadFileController::class);

    Route::resource('ResetPrintKwitansi', ResetPrintKwitansiController::class);

    Route::resource('BungaMenurunFee', C_BungaMenurunFee::class);
    Route::resource('canvasing', CrSurveyVisumController::class);

    //Master
    Route::resource('ms_product', C_MsRateRanges::class);
    Route::get('ms_product_schema', [AdminFeeController::class, 'GetSchemaAngsuran']);
    Route::post('import_ms_product', [C_MsRateRanges::class, 'import']);
    Route::resource('trx-transaction', C_TrxTransaksi::class);
    Route::get('trx-transaction-reports', [C_TrxTransaksi::class, 'GetTransactionReports']);
});


Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
