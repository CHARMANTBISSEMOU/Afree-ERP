<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Contracts\Events\EmployeeCreated;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\JobPosition;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EmployeeCsvController
{
    private const COLUMNS = ['employee_number', 'first_name', 'last_name', 'hire_date', 'email', 'job_code'];
    private const LABELS = [
        'employee_number' => 'matricule', 'first_name' => 'prénom', 'last_name' => 'nom',
        'hire_date' => 'date d’embauche', 'email' => 'adresse e-mail', 'job_code' => 'code du poste',
    ];
    private const SESSION = 'hr.employee_csv_preview';

    public function __construct(private readonly OrganizationContext $context) {}

    public function page(Request $request): View
    {
        $this->organization($request, true);

        return view('hr::employees.csv', ['rows' => null, 'rowErrors' => [], 'token' => null]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->organization($request, true);

        return $this->download('modele-personnel.csv', self::COLUMNS, [
            ['EMP-EXEMPLE', 'Camille', 'Durand', '2026-01-15', '', ''],
        ]);
    }

    public function preview(Request $request): View
    {
        $organization = $this->organization($request, true);
        $request->session()->forget(self::SESSION);
        $request->validate(['csv' => ['required', 'file', 'extensions:csv', 'max:256']], [
            'csv.required' => 'Sélectionnez un fichier CSV.',
            'csv.extensions' => 'Sélectionnez un fichier dont le nom se termine par .csv.',
            'csv.max' => 'Le fichier ne doit pas dépasser 256 Ko.',
        ]);
        $rows = $this->read($request->file('csv')->getPathname());
        [, $rowErrors] = $this->validateRows($organization, $rows);
        $token = $rowErrors === [] ? Str::random(48) : null;
        if ($token !== null) {
            $request->session()->put(self::SESSION, [
                'token' => $token, 'organization' => $organization, 'actor' => (int) $request->user()->id,
                'rows' => $rows, 'expires' => now()->addMinutes(15)->timestamp,
            ]);
        }

        return view('hr::employees.csv', compact('rows', 'rowErrors', 'token'));
    }

    public function confirm(Request $request): RedirectResponse
    {
        $organization = $this->organization($request, true);
        $data = $request->validate(['token' => ['required', 'string', 'size:48']]);
        $actor = (int) $request->user()->id;
        $pending = $request->session()->get(self::SESSION);
        $page = redirect()->route('hr.employees.csv.index');
        if (! is_array($pending) || $pending['organization'] !== $organization || $pending['actor'] !== $actor
            || $pending['expires'] < now()->timestamp || ! hash_equals($pending['token'], $data['token'])) {
            return $page->withErrors(['csv' => 'Cet aperçu a expiré ou a déjà été utilisé. Analysez de nouveau le fichier.']);
        }
        $request->session()->forget(self::SESSION);

        try {
            $count = DB::transaction(function () use ($organization, $pending, $actor): int {
                [$employees, $errors] = $this->validateRows($organization, $pending['rows']);
                if ($errors !== []) {
                    throw ValidationException::withMessages(['csv' => 'Les données ont changé. Aucun dossier créé. Analysez de nouveau le fichier.']);
                }
                foreach ($employees as $attributes) {
                    $employee = Employee::create($attributes + ['organization_id' => $organization, 'created_by' => $actor]);
                    event(new EmployeeCreated($employee->id, $organization, $actor));
                }

                return count($employees);
            });
        } catch (ValidationException $exception) {
            return $page->withErrors($exception->errors());
        } catch (UniqueConstraintViolationException) {
            return $page->withErrors(['csv' => 'Un matricule ou une adresse e-mail existe déjà. Aucun dossier créé.']);
        }

        return redirect()->route('hr.employees.index')->with('hr_csv_notice', $count.' dossier(s) du personnel importé(s).');
    }

    public function export(Request $request): StreamedResponse
    {
        $organization = $this->organization($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', Rule::in([Employee::STATUS_ACTIVE, Employee::STATUS_TERMINATED])],
            'job_position_id' => ['nullable', 'uuid'],
        ]);
        $query = Employee::query()->where('organization_id', $organization)
            ->with(['position' => fn ($query) => $query->where('organization_id', $organization)->select('id', 'code')]);
        $term = trim($filters['q'] ?? '');
        if ($term !== '') {
            $query->where(fn ($nested) => $nested->where('first_name', 'like', '%'.$term.'%')
                ->orWhere('last_name', 'like', '%'.$term.'%')
                ->orWhere('employee_number', 'like', '%'.$term.'%')
                ->orWhere('email', 'like', '%'.$term.'%'));
        }
        foreach (['status', 'job_position_id'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        $rows = $query->lazyById(200)->map(static fn (Employee $employee): array => [
            $employee->employee_number, $employee->first_name, $employee->last_name,
            $employee->hire_date?->toDateString(), $employee->email, $employee->position?->code, $employee->status,
        ]);

        return $this->download('export-personnel.csv', [...self::COLUMNS, 'status'], $rows);
    }

    private function organization(Request $request, bool $write = false): string
    {
        $organization = $request->attributes->get('organization_id');
        $user = (int) $request->user()->id;
        abort_unless(is_string($organization) && $this->context->permits($user, $organization, 'hr.employee.read'), 403);
        abort_if($write && ! $this->context->permits($user, $organization, 'hr.employee.create'), 403);

        return $organization;
    }

    private function read(string $path): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['csv' => 'Ce fichier ne peut pas être lu.']);
        }

        try {
            $first = fgets($stream) ?: '';
            $separator = str_contains($first, ';') ? ';' : ',';
            rewind($stream);
            if (str_starts_with($first, "\xEF\xBB\xBF")) {
                fseek($stream, 3);
            }
            $header = fgetcsv($stream, 0, $separator, '"', '');
            if ($header !== self::COLUMNS) {
                throw ValidationException::withMessages(['csv' => 'Les colonnes ne correspondent pas au modèle. Téléchargez le modèle Personnel et conservez sa première ligne.']);
            }
            $rows = [];
            for ($line = 2; ($row = fgetcsv($stream, 0, $separator, '"', '')) !== false; $line++) {
                if ($line > 201) {
                    throw ValidationException::withMessages(['csv' => 'Le fichier ne doit pas dépasser 200 lignes de données.']);
                }
                if ($row === [null]) {
                    continue;
                }
                if (count($row) !== count(self::COLUMNS) || ! mb_check_encoding($row, 'UTF-8')
                    || count(array_filter($row, static fn ($field) => preg_match('/[\x00-\x1F\x7F]/', (string) $field))) > 0) {
                    throw ValidationException::withMessages(['csv' => "Ligne {$line} : six cellules UTF-8 sont attendues, sans retour à la ligne dans une cellule."]);
                }
                $rows[$line] = array_combine(self::COLUMNS, array_map(static fn ($field) => trim((string) $field), $row));
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['csv' => 'Le fichier ne contient aucun dossier.']);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function validateRows(string $organization, array $rows): array
    {
        $seenNumber = $seenEmail = $valid = $errors = [];
        foreach ($rows as $line => $row) {
            $row['email'] = $row['email'] === '' ? null : mb_strtolower($row['email']);
            $row['job_code'] = $row['job_code'] === '' ? null : $row['job_code'];
            $validator = Validator::make($row, [
                'employee_number' => ['bail', 'required', 'string', 'max:40', Rule::unique('hr_employees')->where('organization_id', $organization)],
                'first_name' => 'required|string|max:100',
                'last_name' => 'required|string|max:100',
                'hire_date' => 'required|date_format:Y-m-d',
                'email' => ['bail', 'nullable', 'email', 'max:190', Rule::unique('hr_employees')->where('organization_id', $organization)],
                'job_code' => 'nullable|string|max:40',
            ], [
                'required' => 'Le champ :attribute est obligatoire.',
                'max' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
                'unique' => 'Ce champ (:attribute) est déjà utilisé dans l’organisation.',
                'hire_date.date_format' => 'Utilisez une date d’embauche valide au format AAAA-MM-JJ.',
                'email.email' => 'L’adresse e-mail n’est pas valide.',
            ], self::LABELS);
            if ($validator->fails()) {
                $errors[$line] = $validator->errors()->all();
                continue;
            }
            $number = mb_strtolower($row['employee_number']);
            $email = $row['email'];
            if (isset($seenNumber[$number]) || ($email !== null && isset($seenEmail[$email]))) {
                $errors[$line][] = 'Matricule ou e-mail en double dans ce fichier.';
                continue;
            }
            $seenNumber[$number] = true;
            if ($email !== null) {
                $seenEmail[$email] = true;
            }
            $positionId = null;
            if ($row['job_code'] !== null) {
                $positionId = JobPosition::query()->where('organization_id', $organization)
                    ->where('code', $row['job_code'])->where('active', true)->value('id');
                if ($positionId === null) {
                    $errors[$line][] = 'Aucun poste actif ne correspond à ce code dans l’organisation.';
                    continue;
                }
            }
            unset($row['job_code']);
            $valid[] = $row + ['job_position_id' => $positionId];
        }

        return [$valid, $errors];
    }

    private function download(string $name, array $columns, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($columns, $rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $columns, ';', '"', '', "\r\n");
            foreach ($rows as $row) {
                $row = array_map(static function ($value): string {
                    $cell = (string) $value;
                    return preg_match('/^(?:[\p{Z}\s\x{FEFF}]*[=+@-]|[\t\r\n])/u', $cell) === 1 ? "'".$cell : $cell;
                }, $row);
                fputcsv($output, $row, ';', '"', '', "\r\n");
            }
            fclose($output);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
