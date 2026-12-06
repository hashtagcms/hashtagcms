<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Models\AdminBaseModel;
use HashtagCms\Models\User;
use HashtagCms\Testing\TestCase;

/** getEnumValues reads the allowed values on SQLite and PostgreSQL too (it gave an empty list off MySQL). */
class EnumValuesTest extends TestCase
{
    public function test_author_types_come_from_the_schema(): void
    {
        $this->assertSame(['Visitor', 'Staff'], (new User())->getUserTypes());
    }

    public function test_other_enum_columns_are_read_too(): void
    {
        $this->assertSame(['vertical', 'horizotnal'], AdminBaseModel::getEnumValues('hooks', 'direction'));
    }
}
