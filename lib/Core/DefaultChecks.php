<?php

declare(strict_types=1);

namespace SeoAudit\Core;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\Content\AbsoluteInternalCheck;
use SeoAudit\Core\Check\Content\BrokenInternalCheck;
use SeoAudit\Core\Check\Content\FilenameTextCheck;
use SeoAudit\Core\Check\Content\H1Check;
use SeoAudit\Core\Check\Content\HeadingOrderCheck;
use SeoAudit\Core\Check\Content\InternalLinksCheck;
use SeoAudit\Core\Check\Content\LinkTextCheck;
use SeoAudit\Core\Check\Content\MainLandmarkCheck;
use SeoAudit\Core\Check\Content\WordCountCheck;
use SeoAudit\Core\Check\Geo\AnswerFirstCheck;
use SeoAudit\Core\Check\Geo\DateCheck;
use SeoAudit\Core\Check\Geo\InitialHtmlCheck;
use SeoAudit\Core\Check\Geo\JsonLdTypeCheck;
use SeoAudit\Core\Check\Geo\JsonLdValidCheck;
use SeoAudit\Core\Check\Geo\MarkupHintsCheck;
use SeoAudit\Core\Check\Geo\ProductOffersCheck;
use SeoAudit\Core\Check\Geo\PublisherCheck;
use SeoAudit\Core\Check\Geo\SelfContainedSectionsCheck;
use SeoAudit\Core\Check\Index\BreadcrumbMarkupCheck;
use SeoAudit\Core\Check\Index\CanonicalCheck;
use SeoAudit\Core\Check\Index\HreflangCheck;
use SeoAudit\Core\Check\Index\RestrictedExposedCheck;
use SeoAudit\Core\Check\Index\RobotsCheck;
use SeoAudit\Core\Check\Index\SitemapCheck;
use SeoAudit\Core\Check\Keyword\KeywordDensityCheck;
use SeoAudit\Core\Check\Keyword\KeywordPlacementCheck;
use SeoAudit\Core\Check\Keyword\KeywordUniqueCheck;
use SeoAudit\Core\Check\Media\AltCheck;
use SeoAudit\Core\Check\Media\AltQualityCheck;
use SeoAudit\Core\Check\Media\DimensionsCheck;
use SeoAudit\Core\Check\Media\LazyFirstCheck;
use SeoAudit\Core\Check\Media\PdfLinkTextCheck;
use SeoAudit\Core\Check\Media\PdfTitleCheck;
use SeoAudit\Core\Check\Media\VideoMarkupCheck;
use SeoAudit\Core\Check\Meta\DescriptionCheck;
use SeoAudit\Core\Check\Meta\DescriptionUniqueCheck;
use SeoAudit\Core\Check\Meta\HtmlLangCheck;
use SeoAudit\Core\Check\Meta\TitleCheck;
use SeoAudit\Core\Check\Meta\TitleUniqueCheck;
use SeoAudit\Core\Check\Readability\LongParagraphsCheck;
use SeoAudit\Core\Check\Readability\LongSentencesCheck;
use SeoAudit\Core\Check\Readability\PassiveCheck;
use SeoAudit\Core\Check\Readability\ReadingEaseCheck;
use SeoAudit\Core\Check\Readability\SubheadingDistributionCheck;

/** Alle Prüfungen in der Reihenfolge der Tabellen. */
final class DefaultChecks
{
    /** @return list<CheckInterface> */
    public static function all(): array
    {
        return [
            new TitleCheck(),
            new TitleUniqueCheck(),
            new DescriptionCheck(),
            new DescriptionUniqueCheck(),
            new HtmlLangCheck(),
            new RobotsCheck(),
            new CanonicalCheck(),
            new SitemapCheck(),
            new HreflangCheck(),
            new RestrictedExposedCheck(),
            new BreadcrumbMarkupCheck(),
            new MainLandmarkCheck(),
            new H1Check(),
            new HeadingOrderCheck(),
            new FilenameTextCheck(),
            new WordCountCheck(),
            new InternalLinksCheck(),
            new LinkTextCheck(),
            new BrokenInternalCheck(),
            new AbsoluteInternalCheck(),
            new AltCheck(),
            new AltQualityCheck(),
            new DimensionsCheck(),
            new LazyFirstCheck(),
            new PdfLinkTextCheck(),
            new PdfTitleCheck(),
            new VideoMarkupCheck(),
            new KeywordPlacementCheck('title', 4, Severity::Error),
            new KeywordPlacementCheck('h1', 4, Severity::Error),
            new KeywordPlacementCheck('description', 2, Severity::Warning),
            new KeywordPlacementCheck('first_paragraph', 2, Severity::Warning),
            new KeywordPlacementCheck('slug', 1, Severity::Warning),
            new KeywordPlacementCheck('subheading', 1, Severity::Warning),
            new KeywordPlacementCheck('alt', 1, Severity::Warning),
            new KeywordDensityCheck(),
            new KeywordUniqueCheck(),
            new LongSentencesCheck(),
            new LongParagraphsCheck(),
            new SubheadingDistributionCheck(),
            new PassiveCheck(),
            new ReadingEaseCheck(),
            new InitialHtmlCheck(),
            new AnswerFirstCheck(),
            new SelfContainedSectionsCheck(),
            new JsonLdValidCheck(),
            new JsonLdTypeCheck(),
            new ProductOffersCheck(),
            new PublisherCheck(),
            new MarkupHintsCheck(),
            new DateCheck(),
        ];
    }
}
