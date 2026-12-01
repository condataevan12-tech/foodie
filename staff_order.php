$query = "SELECT orders.*, users.first_name, users.last_name 
          FROM orders 
          JOIN users ON orders.user_id = users.id 
          WHERE status = 'Pending' 
          ORDER BY order_date ASC";