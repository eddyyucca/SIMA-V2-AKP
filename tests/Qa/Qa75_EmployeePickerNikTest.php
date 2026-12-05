<?php

namespace Tests\Qa;

use App\Models\Employee;
use Tests\TestCase;
use Tests\UsesDemoData;

/** Pilihan karyawan di serah terima aset menampilkan NIK (dan NIK bisa dicari). */
class Qa75_EmployeePickerNikTest extends TestCase
{
    use UsesDemoData;

    public function test_active_employee_options_include_the_nik_and_skip_resigned(): void
    {
        $a = Employee::create(['nik' => '99900011', 'name' => 'Budi Uji', 'email' => 'budi-uji@x.test', 'status' => 'active']);
        $b = Employee::create(['name' => 'Tanpa Nik Uji', 'email' => 'tanpanik-uji@x.test', 'status' => 'active']);
        $c = Employee::create(['nik' => '99900012', 'name' => 'Resign Uji', 'email' => 'resign-uji@x.test', 'status' => 'resigned']);

        $o = Employee::activeOptionsWithNik();

        $this->assertSame('Budi Uji (NIK 99900011)', $o[$a->id]);
        $this->assertSame('Tanpa Nik Uji', $o[$b->id]);
        $this->assertArrayNotHasKey($c->id, $o);
    }
}
