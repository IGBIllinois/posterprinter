<?php

class papertype {

	////////////////Private Variables//////////

        private $db; //mysql database object
        private $id;
	private $name;
	private $cost;
	private $width;
	private $available;
	private $default;
	private $time_created;

	////////////////Public Functions///////////

        public function __construct($db,$id = 0) {
                $this->db = $db;
                
		if ($id != 0) {
			$this->get_papertype($id);
		}
        }
        public function __destruct() { }

	private function name_in_use($name, $excludeId = 0) {
		$sql = "SELECT COUNT(1) AS c FROM paperTypes WHERE paperTypes_name=:name AND paperTypes_available=1 AND paperTypes_id<>:ex";
		$result = $this->db->query($sql, array(':name'=>$name, ':ex'=>(int) $excludeId));
		return isset($result[0]['c']) && ((int) $result[0]['c']) > 0;
	}

	public function create($name,$cost,$width,$default = 0) {
                $error = false;
                $message = "";
                if ($name == "") {
                        $message .= functions::alert("Please enter a paper type name",0);
                        $error = true;
                }
                elseif ($this->name_in_use($name)) {
                        $message .= functions::alert("A paper type named \"" . htmlspecialchars($name, ENT_QUOTES) . "\" already exists.",0);
                        $error = true;
                }
                if (!verify::verify_cost($cost)) {
                        $message .= functions::alert("Please enter a valid cost</b>",0);
                        $error = true;
                }

                if (($width == "") || ($width > settings::get_printer_max_width()) || !(preg_match("/^[0-9]{1,2}$/", $width))) {
                        $message .= functions::alert("Please enter a valid width.  The maximum is " . settings::get_printer_max_width(),0);
                        $error = true;
                }

                if ($error == 0) {
                        $available = 1;

	                if ($default) { 
				$this->remove_default_papertype();
                	}

			$insert_array['paperTypes_name'] = $name;
			$insert_array['paperTypes_cost'] = $cost;
			$insert_array['paperTypes_width'] = $width;
			$insert_array['paperTypes_available'] = $available;
			$insert_array['paperTypes_default'] = $default; 

	                $id = $this->db->build_insert("paperTypes",$insert_array);
        	        $message = "Paper Type successfully added";
                	return array('RESULT'=>TRUE,
				'ID'=>$id,
				'MESSAGE'=>$message);
		}
		else {
			return array('RESULT'=>FALSE,
				'MESSAGE'=>$message);

		}

	}

	public function get_id() {
		return $this->id;
	}
	public function get_name() {
		return $this->name;
	}
	public function get_cost() {
		return $this->cost;
	}
	public function get_width() {
		return $this->width;
	}
	public function get_available() {
		return $this->available;
	}
	public function get_default() {
		return $this->default;
	}

	public function get_time_created() {
		return $this->time_created;
	
	}
        //delet()
        //deletes paper type
	public function delete() {
		$sql = "UPDATE paperTypes SET paperTypes_available=0 WHERE paperTypes_id=:papertype_id LIMIT 1";
		$parameters = array(
			':papertype_id'=>$this->get_id()
		);
                return $this->db->non_select_query($sql,$parameters);


	}

	//set_available()
	//$available - bool/int - whether users can see and select this paper type
	//returns the result of the update query
	public function set_available($available) {
		$sql = "UPDATE paperTypes SET paperTypes_available=:available WHERE paperTypes_id=:papertype_id LIMIT 1";
		$parameters = array(
			':available'=>($available ? 1 : 0),
			':papertype_id'=>$this->get_id()
		);
		return $this->db->non_select_query($sql,$parameters);
	}

	//update()
        //$name - string - name of paper type
        //$cost - decimal - cost of paper type
        //$width - integer - width of paper type
        //returns paper type id of new paper type.
        //this functions creates a new paper type, then marks the current one inactive
        //this is done to keep consistancy in the database for the previous orders. 
	public function update($name,$cost,$width) {
		$name = trim(rtrim($name));
		$cost = trim(rtrim($cost));
		$width = trim(rtrim($width));
		if (($this->get_name() == $name) && ($this->get_cost() == $cost) && ($this->get_width() == $width)) {
			$message = functions::alert("No fields were updated");
			return array('RESULT'=>false,'MESSAGE'=>$message);
		}
		// Update this same row in place. Orders reference it by id and keep their
		// stored totals, so they are unaffected. Only create() (Add) makes new rows.
		$error = false;
		$message = "";
		if ($name == "") {
			$message .= functions::alert("Please enter a paper type name",0);
			$error = true;
		}
		elseif ($this->name_in_use($name, $this->get_id())) {
			$message .= functions::alert("A paper type named \"" . htmlspecialchars($name, ENT_QUOTES) . "\" already exists.",0);
			$error = true;
		}
		if (!verify::verify_cost($cost)) {
			$message .= functions::alert("Please enter a valid cost",0);
			$error = true;
		}
		if (($width == "") || ($width > settings::get_printer_max_width()) || !(preg_match("/^[0-9]{1,2}$/", $width))) {
			$message .= functions::alert("Please enter a valid width.  The maximum is " . settings::get_printer_max_width(),0);
			$error = true;
		}
		if ($error) {
			return array('RESULT'=>false,'MESSAGE'=>$message);
		}
		$sql = "UPDATE paperTypes SET paperTypes_name=:name, paperTypes_cost=:cost, paperTypes_width=:width WHERE paperTypes_id=:papertype_id LIMIT 1";
		$parameters = array(
			':name'=>$name,
			':cost'=>$cost,
			':width'=>$width,
			':papertype_id'=>$this->get_id()
		);
		$result = $this->db->non_select_query($sql,$parameters);
		if ($result) {
			return array('RESULT'=>true,'MESSAGE'=>"<br>Paper Type successfully updated.");
		}
		return array('RESULT'=>false,'MESSAGE'=>functions::alert("Update failed",0));
	}

	public function set_default() {
		$this->remove_default_papertype();
		$sql = "UPDATE paperTypes SET paperTypes_default=1 WHERE paperTypes_id=:papertype_id";
		$parameters = array(
                        ':papertype_id'=>$this->get_id()
                );

                return $this->db->non_select_query($sql,$parameters);



	}
/////////////////Private Functions//////////////



	private function get_papertype($id) {

		$sql = "SELECT * FROM paperTypes WHERE paperTypes_id=:papertype_id LIMIT 1";
		$parameters = array(
                        ':papertype_id'=>$id
                );
		$result = $this->db->query($sql,$parameters);
		if (count($result)) {
			$this->id = $result[0]['paperTypes_id'];
			$this->name = $result[0]['paperTypes_name'];
			$this->cost = $result[0]['paperTypes_cost'];
			$this->width = $result[0]['paperTypes_width'];
			$this->available = $result[0]['paperTypes_available'];
			$this->default = $result[0]['paperTypes_default'];
			$this->time_created = $result[0]['paperTypes_timeCreated'];



		}

	}


	//remove_default_papertype()
        //removes the default flag for the paper type
        private  function remove_default_papertype() {
                $sql = "UPDATE paperTypes SET paperTypes_default=0";
                return $this->db->non_select_query($sql);

        }



}





?>
