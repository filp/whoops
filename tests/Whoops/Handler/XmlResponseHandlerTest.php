<?php
/**
 * Whoops - php errors for cool kids
 */

namespace Whoops\Handler;

use RuntimeException;
use Whoops\TestCase;

class XmlResponseHandlerTest extends TestCase
{
    public function testSimpleValid()
    {
        $handler = new XmlResponseHandler();

        $run = $this->getRunInstance();
        $run->pushHandler($handler);
        $run->register();

        ob_start();
        $run->handleException($this->getException());
        $data = ob_get_clean();

        $this->assertTrue($this->isValidXml($data));

        return simplexml_load_string($data);
    }

    /**
     * @depends testSimpleValid
     */
    public function testSimpleValidFile(\SimpleXMLElement $xml)
    {
        $this->checkField($xml, 'file', $this->getException()->getFile());
    }

    /**
     * @depends testSimpleValid
     */
    public function testSimpleValidLine(\SimpleXMLElement $xml)
    {
        $this->checkField($xml, 'line', (string) $this->getException()->getLine());
    }

    /**
     * @depends testSimpleValid
     */
    public function testSimpleValidType(\SimpleXMLElement $xml)
    {
        $this->checkField($xml, 'type', get_class($this->getException()));
    }

    /**
     * @dataProvider messageProvider
     */
    public function testMessage($message, $expected)
    {
        $run = $this->getRunInstance();
        $run->pushHandler(new XmlResponseHandler());
        $run->register();

        ob_start();
        $run->handleException(new RuntimeException($message));
        $data = ob_get_clean();

        $this->assertTrue($this->isValidXml($data));
        $this->checkField(simplexml_load_string($data), 'message', $expected);
    }

    public static function messageProvider()
    {
        return [
            'markup'             => ['<b> & &amp; "quotes"', '<b> & &amp; "quotes"'],
            'line breaks'        => ["one\n\ttwo", "one\n\ttwo"],
            'invalid UTF-8'      => ["position 1 (\xc3): février", "position 1 (\u{FFFD}): février"],
            'control characters' => ["\x1b[31mred\x1b[0m", "\u{FFFD}[31mred\u{FFFD}[0m"],
            'NUL byte'           => ["before\0after", "before\u{FFFD}after"],
        ];
    }

    /**
     * @dataProvider invalidElementNameKeyProvider
     */
    public function testTraceArgumentKeysThatAreInvalidElementNames($key)
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            $exception = $this->throwWithArgument([$key => 'value']);
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }

        $handler = new XmlResponseHandler();
        $handler->addTraceToOutput(true);

        $run = $this->getRunInstance();
        $run->pushHandler($handler);
        $run->addFrameFilter(function ($frame) {
            return $frame->getFunction() === 'thrower';
        });
        $run->register();

        ob_start();
        $run->handleException($exception);
        $data = ob_get_clean();

        $this->assertTrue($this->isValidXml($data));
        $this->assertStringContains('value', $data);
    }

    public static function invalidElementNameKeyProvider()
    {
        return [
            'empty string'           => [''],
            'only invalid chars'     => ['!!!'],
            'starts with a digit'    => ['2024-01-01'],
            'starts with a hyphen'   => ['-flag'],
            'starts with a period'   => ['.hidden'],
        ];
    }

    private function throwWithArgument(array $argument)
    {
        try {
            $this->thrower($argument);
        } catch (RuntimeException $exception) {
            return $exception;
        }
    }

    private function thrower(array $argument)
    {
        throw new RuntimeException('thrown');
    }

    /**
     * Helper for testSimpleValid*
     */
    private function checkField(\SimpleXMLElement $xml, $field, $value)
    {
        $list = $xml->xpath('/root/error/'.$field);
        $this->assertArrayHasKey(0, $list);
        $this->assertSame($value, (string) $list[0]);
    }

    private function getException()
    {
        return new RuntimeException();
    }

    /**
     * See if passed string is a valid XML document
     * @param  string $data
     * @return bool
     */
    private function isValidXml($data)
    {
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data);
        libxml_use_internal_errors($prev);
        return $xml !== false;
    }
}
