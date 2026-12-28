---
description: Install and contribute to Maho language packs via Composer to localize your ecommerce store, using the official translation platform for fixes and new phrasings.
---

# Language packs

## Introduction

Maho natively provides many language packs to allow you to create a great
ecommerce project in the language that your market requires.

[Check the complete list of official installable language packs for Maho](https://packagist.org/?query=maho-language){target=_blank}

## Install a language pack

From within your project folder, simply

```
composer require mahocommerce/maho-language-xx_xx
```

!!! note
    Remember to replace `xx_xx` with the code of the locale you're about to install.

## Language packs for the development version

A released language pack belongs to a released Maho version. If your project runs the `main` branch of Maho,
install the development version of the pack. It has the translations of the new texts and email templates:

```
composer require mahocommerce/maho-language-xx_xx:dev-main
```

Do not use it with a released Maho version. Its email templates can need features that your version does not have.

## Regional locales

The language pack of a regional locale, such as `de_CH`, can use the texts of a parent pack, such as `de_DE`. The
regional pack then has only the texts that are different, or no texts at all. The number and date formats stay those
of the regional locale.

The regional pack names the fallback locale in its `composer.json`:

```json
{
    "name": "mahocommerce/maho-language-de_ch",
    "type": "maho-module",
    "extra": {
        "maho": {
            "locale-fallback": {
                "de_CH": "de_DE"
            }
        }
    }
}
```

The pack does not have to require the parent pack. If the parent pack is not installed, the store shows the English
source text. Add the parent pack to `require` when Composer must install both.

A project can set or change a fallback without a pack, in an XML file in `app/etc/modules/`:

```xml
<config>
    <global>
        <locale>
            <fallback>
                <de_CH>de_DE</de_CH>
            </fallback>
        </locale>
    </global>
</config>
```

Flush the cache after you change a fallback.

Maho looks for each text in this order:

1. The regional locale, `de_CH`
2. Its fallback locale, `de_DE`
3. The English source text

A translation that is equal to the English source text counts as missing.

An email template is one file, so Maho uses the full template of the first locale that has it: the regional locale,
its fallback locale, the default locale, the fallback of the default locale, then `en_US`.

Maho uses one fallback for each locale. It does not read the fallback of the fallback locale.

## Contribute to a translation

If your language pack has a mistake, or you want to rephrase one of the translations, head over to
[Maho's translation platform](https://translate.mahocommerce.com/){target=_blank}, select the language you
want to work on and go from there.

For any question, feel free to contact us via any of the links in the footer of this website.