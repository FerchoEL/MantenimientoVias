<?php

namespace Tests\Feature;

use App\Filament\Resources\MaintenanceServices\Pages\ViewMaintenanceService;
use App\Filament\Resources\MaintenanceServices\RelationManagers\SupervisorAssignmentsRelationManager;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\MaintenanceService;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\DatabaseTestCase;

class UserAdministrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo(Carbon::parse('2026-11-10 12:00:00', config('app.timezone')));
    }

    public function test_administrator_creates_supervisor_with_a_single_spatie_role_and_secure_password(): void
    {
        $this->actingAs($this->userWithRole('Administrador'), 'web');

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Supervisor de prueba',
                'email' => 'supervisor@example.test',
                'role' => 'Supervisor',
                'password' => 'Segura123!Clave',
                'password_confirmation' => 'Segura123!Clave',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $supervisor = User::query()->where('email', 'supervisor@example.test')->sole();
        $this->assertTrue($supervisor->hasRole('Supervisor', 'web'));
        $this->assertSame(['Supervisor'], $supervisor->getRoleNames()->all());
        $this->assertTrue(password_verify('Segura123!Clave', $supervisor->password));
        $this->assertNotSame('Segura123!Clave', $supervisor->password);
    }

    public function test_user_validation_messages_are_translated_to_spanish(): void
    {
        User::factory()->create(['email' => 'duplicado@example.test']);

        $this->assertSame('El campo Nombre completo es obligatorio.', Validator::make([], ['name' => ['required']])->errors()->first('name'));
        $this->assertSame('El campo Correo electrónico debe ser una dirección de correo válida.', Validator::make(['email' => 'invalido'], ['email' => ['email']])->errors()->first('email'));
        $this->assertSame('El valor del campo Correo electrónico ya está en uso.', Validator::make(['email' => 'duplicado@example.test'], ['email' => ['unique:users,email']])->errors()->first('email'));
        $this->assertSame('La contraseña debe tener al menos 8 caracteres.', Validator::make(['password' => 'Corta1!'], ['password' => ['min:8']])->errors()->first('password'));
        $this->assertSame('El campo Contraseña inicial debe contener al menos una letra mayúscula y una minúscula.', Validator::make(['password' => 'solominusculas'], ['password' => [Password::min(8)->mixedCase()->numbers()->symbols()]])->errors()->first('password'));
        $this->assertSame('El campo Contraseña inicial debe contener al menos un número.', Validator::make(['password' => 'ClaveSegura!!'], ['password' => [Password::min(8)->mixedCase()->numbers()->symbols()]])->errors()->first('password'));
        $this->assertSame('El campo Contraseña inicial debe contener al menos un símbolo.', Validator::make(['password' => 'ClaveSegura12'], ['password' => [Password::min(8)->mixedCase()->numbers()->symbols()]])->errors()->first('password'));
        $this->assertSame('El campo Contraseña inicial debe coincidir con Confirmar contraseña.', Validator::make(['password' => 'ClaveSegura12!', 'password_confirmation' => 'OtraClave12!'], ['password' => ['same:password_confirmation']])->errors()->first('password'));

        $this->actingAs($this->userWithRole('Administrador'), 'web');
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Usuario corto',
                'email' => 'corto@example.test',
                'role' => 'Supervisor',
                'password' => 'Corta1!',
                'password_confirmation' => 'Corta1!',
            ])
            ->call('create')
            ->assertHasFormErrors(['password'])
            ->assertSee('La contraseña debe tener al menos 8 caracteres.');
    }

    public function test_user_form_rejects_seven_character_password_and_accepts_an_eight_character_password(): void
    {
        $this->actingAs($this->userWithRole('Administrador'), 'web');

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Contraseña corta',
                'email' => 'siete@example.test',
                'role' => 'Supervisor',
                'password' => 'Corta1!',
                'password_confirmation' => 'Corta1!',
            ])
            ->call('create')
            ->assertHasFormErrors(['password'])
            ->assertSee('La contraseña debe tener al menos 8 caracteres.');

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Contraseña válida',
                'email' => 'ocho@example.test',
                'role' => 'Supervisor',
                'password' => 'Clave12!',
                'password_confirmation' => 'Clave12!',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(password_verify('Clave12!', User::query()->where('email', 'ocho@example.test')->sole()->password));
    }

    public function test_editing_a_user_with_an_empty_password_preserves_the_current_password(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $user = User::factory()->create(['password' => 'Clave12!']);
        $user->assignRole('Supervisor');
        $password = $user->password;
        $this->actingAs($administrator, 'web');

        Livewire::test(EditUser::class, ['record' => $user->id])
            ->fillForm([
                'name' => 'Supervisor corregido',
                'email' => $user->email,
                'role' => 'Supervisor',
                'password' => null,
                'password_confirmation' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame('Supervisor corregido', $user->fresh()->name);
    }

    public function test_administrator_can_create_a_chief_and_only_administrators_can_manage_users(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $this->actingAs($administrator, 'web');

        $this->get(UserResource::getUrl())->assertOk();
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Jefe de prueba',
                'email' => 'jefe@example.test',
                'role' => 'Jefe de supervisores',
                'password' => 'Segura123!Clave',
                'password_confirmation' => 'Segura123!Clave',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(User::query()->where('email', 'jefe@example.test')->sole()->hasRole('Jefe de supervisores', 'web'));

        foreach (['Supervisor', 'Jefe de supervisores'] as $role) {
            $this->actingAs($this->userWithRole($role), 'web');
            $this->get(UserResource::getUrl())->assertForbidden();
            Livewire::test(CreateUser::class)->assertForbidden();
        }
    }

    public function test_last_administrator_cannot_be_demoted_and_user_deletion_is_not_available(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $this->actingAs($administrator, 'web');

        Livewire::test(EditUser::class, ['record' => $administrator->id])
            ->fillForm(['role' => 'Supervisor'])
            ->call('save')
            ->assertHasErrors(['role']);

        $this->assertTrue($administrator->fresh()->hasRole('Administrador', 'web'));
        Livewire::test(EditUser::class, ['record' => $administrator->id])
            ->assertActionDoesNotExist('delete');
    }

    public function test_administrator_and_chief_can_assign_an_existing_supervisor_to_a_service(): void
    {
        $service = MaintenanceService::factory()->create();
        $supervisor = $this->userWithRole('Supervisor');

        foreach (['Administrador', 'Jefe de supervisores'] as $role) {
            $this->actingAs($this->userWithRole($role), 'web');

            Livewire::test(SupervisorAssignmentsRelationManager::class, [
                'ownerRecord' => $service,
                'pageClass' => ViewMaintenanceService::class,
            ])
                ->callAction(TestAction::make(CreateAction::class)->table(), [
                    'user_id' => $supervisor->id,
                    'start_date' => '2026-11-01',
                    'end_date' => $role === 'Administrador' ? '2026-11-10' : null,
                    'active' => true,
                ])
                ->assertHasNoFormErrors();
        }

        $this->assertSame(2, $service->supervisorAssignments()->where('user_id', $supervisor->id)->count());
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }
}
