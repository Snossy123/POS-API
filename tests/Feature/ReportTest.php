<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportTest extends TestCase
{
    #[DataProvider('reportTypesProvider')]
    public function test_manager_can_fetch_each_report_type(string $type): void
    {
        $this->actingAsManager();
        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();

        $this->getJson("/api/reports?type={$type}&from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonIsArray();
    }

    public static function reportTypesProvider(): array
    {
        return [
            ['sales'],
            ['purchases'],
            ['profits'],
            ['top-selling'],
            ['purchased-items'],
            ['sold-items'],
        ];
    }

    public function test_voided_sales_are_excluded_from_sales_report(): void
    {
        $this->actingAsAdmin();
        $product = $this->createProduct(['price' => 100]);
        $employee = $this->createEmployeeForSale();
        $date = now()->toDateString();

        $active = $this->createSaleInvoice($product, $employee, null, ['date' => $date, 'total' => 100]);
        $voided = $this->createSaleInvoice($product, $employee, null, [
            'date' => $date,
            'total' => 200,
            'status' => 'void',
        ]);

        unset($active, $voided);

        $response = $this->getJson("/api/reports?type=sales&from={$date}&to={$date}")
            ->assertOk();

        $rows = collect($response->json());
        $this->assertSame(1, $rows->sum('invoices'));
        $this->assertSame(100.0, (float) $rows->sum('total'));
    }

    public function test_invalid_report_type_returns_400(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/reports?type=unknown')
            ->assertStatus(400)
            ->assertJsonPath('error', 'Invalid report type');
    }

    public function test_cashier_cannot_access_reports(): void
    {
        $this->actingAsCashier();

        $this->getJson('/api/reports?type=sales')->assertForbidden();
    }

    public function test_manager_can_list_employee_sales_totals_for_date_range(): void
    {
        $this->actingAsManager();
        $product = $this->createProduct(['price' => 50]);
        $seller = $this->createEmployeeForSale();
        $other = $this->createEmployeeForSale();
        $inRange = now()->toDateString();
        $outOfRange = now()->subMonths(2)->toDateString();

        $this->createSaleInvoice($product, $seller, null, ['date' => $inRange, 'total' => 50]);
        $this->createSaleInvoice($product, $seller, null, [
            'date' => $inRange,
            'total' => 80,
            'refund_amount' => 20,
            'status' => 'partial_refund',
        ]);
        $this->createSaleInvoice($product, $seller, null, ['date' => $outOfRange, 'total' => 999]);
        $this->createSaleInvoice($product, $other, null, ['date' => $inRange, 'total' => 30]);

        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();

        $response = $this->getJson("/api/reports/employees?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $rows = collect($response->json('employees'));
        $sellerRow = $rows->firstWhere('id', $seller->id);
        $otherRow = $rows->firstWhere('id', $other->id);

        $this->assertNotNull($sellerRow);
        $this->assertSame(2, (int) $sellerRow['invoice_count']);
        $this->assertSame(130.0, (float) $sellerRow['total_sales']);
        $this->assertSame(20.0, (float) $sellerRow['total_refunds']);
        $this->assertSame(110.0, (float) $sellerRow['net_sales']);

        $this->assertNotNull($otherRow);
        $this->assertSame(1, (int) $otherRow['invoice_count']);
        $this->assertSame(30.0, (float) $otherRow['total_sales']);
    }

    public function test_employee_sales_list_excludes_voided_invoices_from_totals(): void
    {
        $this->actingAsAdmin();
        $product = $this->createProduct(['price' => 100]);
        $seller = $this->createEmployeeForSale();
        $date = now()->toDateString();

        $this->createSaleInvoice($product, $seller, null, ['date' => $date, 'total' => 100]);
        $this->createSaleInvoice($product, $seller, null, [
            'date' => $date,
            'total' => 200,
            'status' => 'void',
        ]);

        $response = $this->getJson("/api/reports/employees?from={$date}&to={$date}")
            ->assertOk();

        $row = collect($response->json('employees'))->firstWhere('id', $seller->id);

        $this->assertSame(1, (int) $row['invoice_count']);
        $this->assertSame(100.0, (float) $row['total_sales']);
        $this->assertSame(1, (int) $row['void_count']);
    }

    public function test_manager_can_view_employee_invoice_report(): void
    {
        $this->actingAsManager();
        $product = $this->createProduct(['price' => 40]);
        $seller = $this->createEmployeeForSale();
        $date = now()->toDateString();

        $invoice = $this->createSaleInvoice($product, $seller, null, [
            'date' => $date,
            'total' => 40,
            'invoice_number' => 'INV-EMP-1',
        ]);
        $this->createSaleInvoice($product, $seller, null, [
            'date' => $date,
            'total' => 90,
            'status' => 'void',
        ]);

        $response = $this->getJson("/api/reports/employees/{$seller->id}?from={$date}&to={$date}")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('report.employee.id', $seller->id)
            ->assertJsonPath('report.summary.invoice_count', 1)
            ->assertJsonPath('report.summary.void_count', 1)
            ->assertJsonCount(1, 'report.invoices');

        $this->assertSame(40.0, (float) $response->json('report.summary.total_sales'));
        $this->assertSame($invoice->id, $response->json('report.invoices.0.id'));
        $this->assertSame('INV-EMP-1', $response->json('report.invoices.0.invoice_number'));
    }

    public function test_cashier_cannot_access_employee_sales_reports(): void
    {
        $cashier = $this->actingAsCashier();

        $this->getJson('/api/reports/employees')->assertForbidden();
        $this->getJson("/api/reports/employees/{$cashier->id}")->assertForbidden();
    }
}
