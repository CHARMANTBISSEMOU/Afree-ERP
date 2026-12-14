<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Validateur JSON Schema minimal pour les tests : seulement les mots-clés utilisés par
 * packages/afree-base/schemas/module.schema.json (type, required, properties, additionalProperties,
 * items, pattern, enum, minimum, minItems, oneOf, $ref local). Un mot-clé non géré fait échouer le test
 * au lieu d'être ignoré en silence.
 */
final class MiniJsonSchema
{
    private const IGNORED = ['$schema', 'title', 'description', '$defs'];

    private const KNOWN = ['type', 'required', 'properties', 'additionalProperties', 'items', 'pattern', 'enum', 'minimum', 'minItems', 'oneOf', '$ref'];

    /** @param array<string, mixed> $root */
    public function __construct(private readonly array $root) {}

    public static function fromFile(string $path): self
    {
        return new self(json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR));
    }

    /** @return list<string> messages d'erreur, vide si valide */
    public function errors(mixed $data): array
    {
        return $this->check($data, $this->root, '$');
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function check(mixed $data, array $schema, string $path): array
    {
        foreach (array_keys($schema) as $keyword) {
            if (! in_array($keyword, [...self::KNOWN, ...self::IGNORED, 'properties'], true)) {
                throw new RuntimeException('Mot-clé JSON Schema non géré par MiniJsonSchema : '.$keyword);
            }
        }
        if (isset($schema['$ref'])) {
            return $this->check($data, $this->resolve($schema['$ref']), $path);
        }
        $e = [];
        if (isset($schema['oneOf'])) {
            $matches = 0;
            foreach ($schema['oneOf'] as $branch) {
                if ($this->check($data, $branch, $path) === []) {
                    $matches++;
                }
            }
            if ($matches !== 1) {
                $e[] = $path.' : doit correspondre à exactement une forme autorisée ('.$matches.' trouvées)';
            }
        }
        if (isset($schema['type']) && ! $this->isType($data, $schema['type'])) {
            return [...$e, $path.' : type attendu '.json_encode($schema['type'])];
        }
        if (isset($schema['enum']) && ! in_array($data, $schema['enum'], true)) {
            $e[] = $path.' : valeur hors énumération';
        }
        if (is_string($data) && isset($schema['pattern']) && ! preg_match('~'.str_replace('~', '\~', $schema['pattern']).'~D', $data)) {
            $e[] = $path.' : ne respecte pas le motif '.$schema['pattern'];
        }
        if ((is_int($data) || is_float($data)) && isset($schema['minimum']) && $data < $schema['minimum']) {
            $e[] = $path.' : inférieur à '.$schema['minimum'];
        }
        if (is_array($data) && array_is_list($data)) {
            if (isset($schema['minItems']) && count($data) < $schema['minItems']) {
                $e[] = $path.' : au moins '.$schema['minItems'].' éléments';
            }
            if (isset($schema['items'])) {
                foreach ($data as $i => $item) {
                    $e = [...$e, ...$this->check($item, $schema['items'], $path.'['.$i.']')];
                }
            }
        }
        if (is_array($data) && ! array_is_list($data)) {
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $data)) {
                    $e[] = $path.' : propriété obligatoire absente « '.$key.' »';
                }
            }
            foreach ($data as $key => $value) {
                if (isset($schema['properties'][$key])) {
                    $e = [...$e, ...$this->check($value, $schema['properties'][$key], $path.'.'.$key)];
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $e[] = $path.' : propriété inconnue « '.$key.' »';
                }
            }
        }

        return $e;
    }

    private function isType(mixed $data, string|array $type): bool
    {
        foreach ((array) $type as $t) {
            $ok = match ($t) {
                'string' => is_string($data),
                'integer' => is_int($data),
                'number' => is_int($data) || is_float($data),
                'boolean' => is_bool($data),
                'null' => $data === null,
                'array' => is_array($data) && array_is_list($data),
                'object' => is_array($data) && ($data === [] || ! array_is_list($data)),
                default => throw new RuntimeException('Type JSON Schema non géré : '.$t),
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function resolve(string $ref): array
    {
        if (! str_starts_with($ref, '#/')) {
            throw new RuntimeException('Seules les références locales sont gérées : '.$ref);
        }
        $node = $this->root;
        foreach (explode('/', substr($ref, 2)) as $part) {
            $node = $node[$part] ?? throw new RuntimeException('Référence introuvable : '.$ref);
        }

        return $node;
    }
}
