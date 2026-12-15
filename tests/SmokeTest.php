<?php

use PHPUnit\Framework\TestCase;

final class SmokeTest extends TestCase
{
    public function testHtml5ParserIsAvailable(): void
    {
        $this->assertTrue(class_exists(\Masterminds\HTML5::class));
    }
}
