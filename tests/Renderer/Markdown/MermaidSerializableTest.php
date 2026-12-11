<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Title;
use Atelier\Diagram\Renderer\Markdown\MermaidSerializable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MermaidSerializable::class)]
final class MermaidSerializableTest extends TestCase
{
    public function testConstructorIsPrivateStaticOnlyHelper(): void
    {
        $class = new \ReflectionClass(MermaidSerializable::class);
        $constructor = $class->getConstructor();

        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());

        // Invoke the guarded constructor body to confirm it is inert.
        $instance = $class->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        $this->assertInstanceOf(MermaidSerializable::class, $instance);
    }

    public function testStrictIdRejectsUnsupportedIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render flowchart to Mermaid: node id "Bad Id" is not a supported identifier.');

        MermaidSerializable::strictId('Bad Id', 'flowchart', 'node id');
    }

    public function testFieldNameRejectsUnsupportedIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render requirement diagram to Mermaid: field name "bad-name" is not a supported identifier.');

        MermaidSerializable::fieldName('bad-name', 'requirement diagram');
    }

    public function testTokenRejectsWhitespace(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render ER diagram to Mermaid: attribute type "var char" is not a supported token.');

        MermaidSerializable::token('var char', 'ER diagram', 'attribute type');
    }

    public function testTextRejectsUnsupportedCharactersAndEmptyText(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render block diagram to Mermaid: block label contains unsupported control characters.');

        MermaidSerializable::text('Bad]', 'block diagram', 'block label', '/[\r\n\]]/', 'contains unsupported control characters');
    }

    public function testTextRejectsEmptyTextAfterTrim(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render block diagram to Mermaid: block label must not be empty.');

        MermaidSerializable::text('   ', 'block diagram', 'block label', '/[\r\n\]]/', 'contains unsupported control characters');
    }

    public function testFrontmatterCarriesTheTitle(): void
    {
        $this->assertSame([], MermaidSerializable::frontmatter(null, 'flowchart'));
        $this->assertSame(['---', 'title: Order flow', '---'], MermaidSerializable::frontmatter(new Title('Order flow'), 'flowchart'));
        $this->assertSame(['---', 'title: "Step: \\"pay\\""', '---'], MermaidSerializable::frontmatter(new Title('Step: "pay"'), 'flowchart'));
        $this->assertSame(['---', 'title: "#1"', '---'], MermaidSerializable::frontmatter(new Title('#1'), 'flowchart'));
    }

    public function testFrontmatterRejectsATitleOnTwoLines(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render flowchart to Mermaid: title contains a line break.');

        MermaidSerializable::frontmatter(new Title("One\nTwo"), 'flowchart');
    }

    public function testLabelIsQuotedOnlyWhenItHoldsSyntax(): void
    {
        $this->assertSame('Plain label', MermaidSerializable::label('Plain label', 'flowchart', 'label'));
        $this->assertSame('"Pay (card)"', MermaidSerializable::label('Pay (card)', 'flowchart', 'label'));
        $this->assertSame('"a;b"', MermaidSerializable::label('a;b', 'flowchart', 'label'));
        $this->assertSame('"Say #quot;hi#quot;"', MermaidSerializable::label('Say "hi"', 'flowchart', 'label'));
    }

    public function testLabelWritesALineBreakAsBr(): void
    {
        $this->assertSame('"Say<br/>hi<br/>there<br/>now"', MermaidSerializable::label("Say\nhi\r\nthere\rnow", 'flowchart', 'label'));
    }

    public function testLabelMustNotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render flowchart to Mermaid: label must not be empty.');
        MermaidSerializable::label(' ', 'flowchart', 'label');
    }

    public function testATitleYamlWouldReadAsAValueIsQuoted(): void
    {
        foreach (['null', 'True', '12', '1.5e3', '0x1F', 'off'] as $text) {
            $this->assertSame(['---', 'title: "'.$text.'"', '---'], MermaidSerializable::frontmatter(new Title($text), 'flowchart'), $text);
        }
        $this->assertSame(['---', 'title: Nullable', '---'], MermaidSerializable::frontmatter(new Title('Nullable'), 'flowchart'));
    }
}
