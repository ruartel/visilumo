<?php

namespace App\Enums;

/** Content studio types. Generated content is never published automatically. */
enum ContentType: string
{
    case MetaTitle = 'meta_title';
    case MetaDescription = 'meta_description';
    case BusinessDescription = 'business_description';
    case ServicePageOutline = 'service_page_outline';
    case Faq = 'faq';
    case GbpPost = 'gbp_post';
    case SocialPost = 'social_post';
    case ReviewResponse = 'review_response';
    case BlogTopics = 'blog_topics';
    case StructuredData = 'structured_data';

    public function label(): string
    {
        return __('ai.enums.content_type.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
