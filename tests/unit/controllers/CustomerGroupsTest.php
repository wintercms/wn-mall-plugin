<?php namespace Winter\Mall\Tests\Unit\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Winter\Mall\Controllers\CustomerGroups;
use Winter\Mall\Models\CustomerGroup;
use Winter\Mall\Models\User;
use Winter\Mall\Tests\MallTestCase;

class CustomerGroupsTest extends MallTestCase
{
    /**
     * @var CustomerGroup
     */
    protected $group;

    /**
     * @var User
     */
    protected $customer;

    /**
     * Create a group with one customer in it.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->group       = new CustomerGroup();
        $this->group->name = 'Test group';
        $this->group->code = 'test-group';
        $this->group->save();

        $this->customer = $this->createCustomer('member@example.com');
        $this->group->users()->save($this->customer);
    }

    /**
     * Check that customers can be added to a group.
     *
     * @return void
     */
    public function test_customer_can_be_added_to_group()
    {
        $customer = $this->createCustomer('other@example.com');

        $this->runHandler('onRelationManageAdd', ['checked' => [$customer->id], '_relation_mode' => 'list']);

        $this->assertEquals($this->group->id, $customer->fresh()->winter_mall_customer_group_id);
    }

    /**
     * Check that removing a customer from a group keeps the account.
     *
     * @return void
     */
    public function test_customer_can_be_removed_from_group()
    {
        $this->runHandler('onRelationButtonRemove', ['checked' => [$this->customer->id]]);

        $this->assertNotNull($this->customer->fresh());
        $this->assertNull($this->customer->fresh()->winter_mall_customer_group_id);
    }

    /**
     * Check that the relation does not offer a customer form.
     *
     * @return void
     */
    public function test_relation_has_no_customer_form()
    {
        $controller = new CustomerGroups();
        $config     = $controller->makeConfig('config_relation.yaml')->users;
        $config     = $controller->makeConfig($config);
        $controller->relationExtendConfig($config, 'users', $this->group);

        $this->assertArrayHasKey('list', $config->manage);
        $this->assertArrayNotHasKey('form', $config->manage);
    }

    /**
     * Check that customer accounts cannot be created, changed or deleted from a group.
     *
     * @dataProvider accountHandlers
     *
     * @return void
     */
    public function test_customer_accounts_are_not_managed_here(string $handler)
    {
        $count = User::count();

        try {
            $this->runHandler($handler, [
                '_relation_mode' => 'form',
                'checked'        => [$this->customer->id],
                'manage_id'      => $handler === 'onRelationManageCreate' ? null : $this->customer->id,
                'User'           => [
                    'name'                  => 'Changed',
                    'surname'               => 'Customer',
                    'email'                 => 'changed@example.com',
                    'password'              => 'changed-password',
                    'password_confirmation' => 'changed-password',
                ],
            ]);
            $this->fail('The handler was not refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame($count, User::count());
        $this->assertSame('member@example.com', $this->customer->fresh()->email);
    }

    /**
     * Get the relation handlers that write to customer accounts.
     *
     * @return array
     */
    public static function accountHandlers(): array
    {
        return [
            'create'        => ['onRelationManageCreate'],
            'update'        => ['onRelationManageUpdate'],
            'delete'        => ['onRelationManageDelete'],
            'delete button' => ['onRelationButtonDelete'],
        ];
    }

    /**
     * Run a relation handler for the group's customers.
     *
     * @param string $handler
     * @param array $data
     * @return mixed
     */
    protected function runHandler(string $handler, array $data)
    {
        $request = Request::create('/', 'POST', $data + ['_relation_field' => 'users']);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');

        $controller = new CustomerGroups();
        $controller->initRelation($this->group, 'users');

        return $controller->$handler();
    }

    /**
     * Create a customer for testing purposes.
     *
     * @param string $email
     * @return User
     */
    protected function createCustomer(string $email): User
    {
        $customer                        = new User();
        $customer->name                  = 'Test';
        $customer->surname               = 'Customer';
        $customer->email                 = $email;
        $customer->password              = 'original-password';
        $customer->password_confirmation = 'original-password';
        $customer->save();

        return $customer;
    }
}
