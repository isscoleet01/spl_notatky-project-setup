<?php
namespace App\Common;

// Багатомовність (i18n). Підтримує українську (uk) та англійську (en).
// Мова визначається cookie -> заголовком Accept-Language -> мовою за замовчуванням.
final class I18n
{
    private array $messages = [];
    private string $locale;

    public function __construct(
        private string $localesDir,
        string $default = 'uk',
        private array $supported = ['uk', 'en']
    ) {
        $this->locale = $default;
    }

    public function detect(?string $cookie, ?string $acceptLanguage): string
    {
        if ($cookie && in_array($cookie, $this->supported, true)) {
            $this->locale = $cookie;
        } elseif ($acceptLanguage) {
            foreach (explode(',', $acceptLanguage) as $part) {
                $code = strtolower(substr(trim($part), 0, 2));
                if (in_array($code, $this->supported, true)) {
                    $this->locale = $code;
                    break;
                }
            }
        }
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, $this->supported, true)) {
            $this->locale = $locale;
        }
    }

    public function locale(): string
    {
        return $this->locale;
    }

    public function supported(): array
    {
        return $this->supported;
    }

    // Переклад ключа. Підставляє параметри виду :name.
    public function t(string $key, array $params = []): string
    {
        $messages = $this->messages[$this->locale] ??= $this->loadLocale($this->locale);
        $text = $messages[$key] ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }
        return $text;
    }

    // Усі переклади поточної мови - віддаються клієнтові (Vue) одним об'єктом.
    public function all(): array
    {
        return $this->messages[$this->locale] ??= $this->loadLocale($this->locale);
    }

    private function loadLocale(string $locale): array
    {
        $file = $this->localesDir . '/' . $locale . '.php';
        return is_file($file) ? (array) require $file : [];
    }
}
